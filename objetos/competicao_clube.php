<?php
require_once __DIR__ . '/clube_historico.php';
class Competicao_clube{
 
    // conexão de banco de dados e nome da tabela
    private $conn;
    private $table_name = "competicao_lista";
 
    // object properties
    public $id;
    public $nome;
	public $ano;
    public $federacao;
	public $sede;
	public $path;
	public $logo;
	public $trofeu;
	public $genero;
	public $tipo;
	public $dono;
	public $id_liga = null;
    private static $migratedMysql = false;
 
    public function __construct($db, $skipMigration = false){
        $this->conn = $db;
        if (!$skipMigration) {
            $this->checkAndMigrateSchema();
        }
    }

    public function checkAndMigrateSchema(){
        if (!$this->conn) {
            return;
        }
        try {
            $driver = '';
            try {
                $driver = strtolower($this->conn->getAttribute(PDO::ATTR_DRIVER_NAME));
            } catch (\Throwable $e) {}

            if ($driver !== 'sqlite') {
                if (self::$migratedMysql) {
                    return;
                }
            }

            // Migração de coluna trofeu nas tabelas principais do MySQL
            if ($driver !== 'sqlite') {
                $checkMysqlCol = function($tableName, $colName, $colDef) {
                    $res = $this->conn->query("SHOW TABLES LIKE '{$tableName}'");
                    if ($res && $res->rowCount() > 0) {
                        $resCol = $this->conn->query("SHOW COLUMNS FROM `{$tableName}` LIKE '{$colName}'");
                        if ($resCol && $resCol->rowCount() == 0) {
                            $this->conn->exec("ALTER TABLE `{$tableName}` ADD COLUMN `{$colName}` {$colDef}");
                        }
                    }
                };
                $checkMysqlCol('competicao_lista', 'trofeu', 'VARCHAR(255) NULL');
                $checkMysqlCol('competicao_lista', 'id_liga', 'INT NULL DEFAULT NULL');
                $checkMysqlCol('liga', 'trofeu', 'VARCHAR(255) NULL');
                $checkMysqlCol('campeonatos_clube', 'trofeu', 'VARCHAR(255) NULL');

                $resIdxLiga = $this->conn->query("SHOW INDEX FROM `competicao_lista` WHERE Key_name = 'idx_comp_lista_id_liga'");
                if ($resIdxLiga && $resIdxLiga->rowCount() == 0) {
                    $this->conn->exec("ALTER TABLE `competicao_lista` ADD INDEX `idx_comp_lista_id_liga` (`id_liga`)");
                }
            }

            // 1. Garantir tabela competicao_alteracoes_log
            if ($driver === 'sqlite') {
                $this->conn->exec("
                    CREATE TABLE IF NOT EXISTS competicao_alteracoes_log (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        id_competicao INTEGER NOT NULL,
                        id_time INTEGER NOT NULL,
                        tipo_acao TEXT NOT NULL,
                        id_jogador_saiu INTEGER NULL,
                        id_jogador_entrou INTEGER NULL,
                        data_alteracao DATETIME DEFAULT CURRENT_TIMESTAMP
                    )
                ");
                $this->conn->exec("CREATE INDEX IF NOT EXISTS idx_cal_comp ON competicao_alteracoes_log (id_competicao)");
                $this->conn->exec("CREATE INDEX IF NOT EXISTS idx_cal_time ON competicao_alteracoes_log (id_time)");

                // 2. Garantir colunas em competicao_opcoes no SQLite se a tabela existir
                $cols = [];
                $res = $this->conn->query("PRAGMA table_info(competicao_opcoes)");
                if ($res) {
                    while ($row = $res->fetch(PDO::FETCH_ASSOC)) {
                        $cols[strtolower($row['name'])] = true;
                    }
                }
                if (!empty($cols)) {
                    $columnsToAdd = [
                        'alteracoeselenco' => "INTEGER DEFAULT 0",
                        'inicioalteracoes' => "TEXT NULL",
                        'fimalteracoes' => "TEXT NULL",
                        'jogadoresadicionais' => "INTEGER DEFAULT 0",
                        'expulso_dois_amarelos' => "INTEGER DEFAULT 0",
                        'tipo_preliminar' => "INTEGER DEFAULT 1",
                        'turnos_pontos_corridos' => "INTEGER DEFAULT 2",
                        'data_inicial' => "TEXT NULL",
                        'max_jogos_dia' => "INTEGER DEFAULT 0",
                        'dias_semana' => "TEXT DEFAULT ''",
                        'intervalo_rodadas' => "INTEGER DEFAULT 1",
                        'intervalo_unidade' => "TEXT DEFAULT 'semanas'",
                        'horarios_jogos' => "TEXT DEFAULT '16:00'",
                        'tipo_times' => "INTEGER DEFAULT 0",
                        'campeonato_ranking' => "INTEGER DEFAULT 10",
                        'capacidade_minima_estadio' => "INTEGER DEFAULT 0",
                        'capacidade_minima_final' => "INTEGER DEFAULT 0",
                        'datas_rodadas' => "TEXT NULL",
                        'pontos_vitoria' => "INTEGER DEFAULT 3",
                        'pontos_empate' => "INTEGER DEFAULT 1"
                    ];
                    foreach ($columnsToAdd as $col => $def) {
                        if (!isset($cols[$col])) {
                            $this->conn->exec("ALTER TABLE competicao_opcoes ADD COLUMN {$col} {$def}");
                        }
                    }
                }

                // Garantir coluna rodada_chave em jogos_clube no SQLite se a tabela existir
                $colsJc = [];
                $resJcSqlite = $this->conn->query("PRAGMA table_info(jogos_clube)");
                if ($resJcSqlite) {
                    while ($row = $resJcSqlite->fetch(PDO::FETCH_ASSOC)) {
                        $colsJc[strtolower($row['name'])] = true;
                    }
                }
                if (!empty($colsJc) && !isset($colsJc['rodada_chave'])) {
                    $this->conn->exec("ALTER TABLE jogos_clube ADD COLUMN rodada_chave TEXT NULL");
                }
            } else {
                $this->conn->exec("
                    CREATE TABLE IF NOT EXISTS competicao_alteracoes_log (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        id_competicao INT NOT NULL,
                        id_time INT NOT NULL,
                        tipo_acao VARCHAR(30) NOT NULL,
                        id_jogador_saiu INT NULL,
                        id_jogador_entrou INT NULL,
                        data_alteracao DATETIME DEFAULT CURRENT_TIMESTAMP,
                        INDEX idx_cal_comp (id_competicao),
                        INDEX idx_cal_time (id_time)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");

                // 2. Garantir colunas em competicao_opcoes no MySQL
                $columnsToAdd = [
                    'alteracoeselenco' => "TINYINT(1) DEFAULT 0",
                    'inicioalteracoes' => "DATE NULL",
                    'fimalteracoes' => "DATE NULL",
                    'jogadoresadicionais' => "INT DEFAULT 0",
                    'expulso_dois_amarelos' => "TINYINT(1) DEFAULT 0",
                    'tipo_preliminar' => "TINYINT(1) DEFAULT 1",
                    'turnos_pontos_corridos' => "TINYINT(1) DEFAULT 2",
                    'data_inicial' => "DATE NULL",
                    'max_jogos_dia' => "INT DEFAULT 0",
                    'dias_semana' => "VARCHAR(50) DEFAULT ''",
                    'intervalo_rodadas' => "INT DEFAULT 1",
                    'intervalo_unidade' => "VARCHAR(10) DEFAULT 'semanas'",
                    'horarios_jogos' => "VARCHAR(255) DEFAULT '16:00'",
                    'zonas_tabela' => "TEXT NULL",
                    'tipo_times' => "TINYINT(1) DEFAULT 0",
                    'campeonato_ranking' => "INT DEFAULT 10",
                    'capacidade_minima_estadio' => "INT DEFAULT 0",
                    'capacidade_minima_final' => "INT DEFAULT 0",
                    'datas_rodadas' => "TEXT NULL",
                    'pontos_vitoria' => "INT DEFAULT 3",
                    'pontos_empate' => "INT DEFAULT 1"
                ];

                foreach ($columnsToAdd as $col => $def) {
                    $res = $this->conn->query("SHOW COLUMNS FROM competicao_opcoes LIKE '{$col}'");
                    if ($res && $res->rowCount() == 0) {
                        $this->conn->exec("ALTER TABLE competicao_opcoes ADD COLUMN {$col} {$def}");
                    }
                }

                // Garantir coluna tipo_times e rodada_chave em jogos_clube no MySQL
                $resJc = $this->conn->query("SHOW COLUMNS FROM jogos_clube LIKE 'tipo_times'");
                if ($resJc && $resJc->rowCount() == 0) {
                    $this->conn->exec("ALTER TABLE jogos_clube ADD COLUMN tipo_times TINYINT(1) DEFAULT 0");
                }
                $resJcRc = $this->conn->query("SHOW COLUMNS FROM jogos_clube LIKE 'rodada_chave'");
                if ($resJcRc && $resJcRc->rowCount() == 0) {
                    $this->conn->exec("ALTER TABLE jogos_clube ADD COLUMN rodada_chave VARCHAR(32) NULL");
                }

                // 3. Garantir tabela competicoes_agrupadas (Visões agregadas salvas)
                $this->conn->exec("
                    CREATE TABLE IF NOT EXISTS competicoes_agrupadas (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        nome VARCHAR(150) NOT NULL,
                        id_competicao_1 INT NOT NULL,
                        id_competicao_2 INT NOT NULL,
                        dono INT NOT NULL,
                        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                        INDEX idx_ca_dono (dono),
                        INDEX idx_ca_comp1 (id_competicao_1),
                        INDEX idx_ca_comp2 (id_competicao_2)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
                ");
                self::$migratedMysql = true;
            }
        } catch (Exception $e) {
            error_log("Erro ao verificar/migrar schema de competicao_opcoes: " . $e->getMessage());
        }
    }
 
    
    // used by select drop-down list
    function read(){
        //select all data
        $query = "SELECT
                    id, nome, ano, federacao, sede, path, logo, trofeu, genero, tipo 
                FROM
                    " . $this->table_name . "
                ORDER BY
                    ano DESC, nome ASC";  

        $stmt = $this->conn->prepare( $query );
        $stmt->execute();

        return $stmt;
    }
    
    // used to read category name by its ID
    function readName(){
     
    $query = "SELECT nome FROM " . $this->table_name . " WHERE id = ? limit 0,1";

    $stmt = $this->conn->prepare( $query );
    $stmt->bindParam(1, $this->id);
    $stmt->execute();

    $row = $stmt->fetch(PDO::FETCH_ASSOC);
     
    $this->name = $row['nome'];
    }
	
	function inserirOpcoes($id_competicao){

		$query = "INSERT INTO
			competicao_opcoes
		SET
			id_competicao=:idcomp";
		
		$stmt = $this->conn->prepare( $query );
		$stmt->bindParam(":idcomp", $id_competicao);
		if($stmt->execute()){
			return true;
		} else {
			return false;
		}
	
	}
	
	
	
	    function inserir(){

        //escrever query
        $query = "INSERT INTO
                    " . $this->table_name . "
                SET
                    nome=:nome, ano=:ano, federacao=:federacao, logo=:logo, trofeu=:trofeu, sede=:sede, genero=:genero, tipo=:tipo, dono=:dono, path=:path, id_liga=:id_liga ";
					
		if($this->logo == ""){
			$this->logo = "0.png";
		}
		if($this->trofeu == ""){
			$this->trofeu = null;
		}

        $this->path = $this->ano . "-" . $this->nome;
        $idLigaVal = (!empty($this->id_liga) && intval($this->id_liga) > 0) ? intval($this->id_liga) : null;

        $stmt = $this->conn->prepare($query);
	

        // posted values
        $this->nome=htmlspecialchars(strip_tags($this->nome));
        $this->ano=htmlspecialchars(strip_tags($this->ano));
        $this->federacao=htmlspecialchars(strip_tags($this->federacao));
        $this->sede=htmlspecialchars(strip_tags($this->sede));
        $this->genero=htmlspecialchars(strip_tags($this->genero));
        $this->tipo=intval($this->tipo ?? 0);
		$this->logo=htmlspecialchars(strip_tags($this->logo));
		$this->trofeu=($this->trofeu !== null) ? htmlspecialchars(strip_tags((string)$this->trofeu)) : null;
		$this->dono=htmlspecialchars(strip_tags($this->dono));
        $this->path=htmlspecialchars(strip_tags($this->path));

        // bind values
        $stmt->bindParam(":nome", $this->nome);
        $stmt->bindParam(":ano", $this->ano);
        $stmt->bindParam(":logo", $this->logo);
        $stmt->bindParam(":trofeu", $this->trofeu);
        $stmt->bindParam(":sede", $this->sede);
        $stmt->bindParam(":genero", $this->genero);
        $stmt->bindParam(":tipo", $this->tipo);
		$stmt->bindParam(":federacao", $this->federacao);
		$stmt->bindParam(":dono", $this->dono);
        $stmt->bindParam(":path", $this->path);
        if ($idLigaVal !== null) {
            $stmt->bindValue(":id_liga", $idLigaVal, PDO::PARAM_INT);
        } else {
            $stmt->bindValue(":id_liga", null, PDO::PARAM_NULL);
        }

        if($stmt->execute()){
			return true;
        } else {
            return false;
        }

    }
	
	    //ler todos os jogadores para o quadro - versão para página com Ajax
    function readAllAjax($item_pesquisado, $dono = null){
		$item_pesquisado = htmlspecialchars(strip_tags($item_pesquisado));

		if($dono === null || $dono === 0 || $dono === '0' || $dono === ''){
			$query = "SELECT * FROM (
                        SELECT
                            a.id, a.nome, a.logo, a.trofeu, a.tipo, f.nome as federacao, f.id as idFederacao, p.id as idSede, p.nome as sede, a.ano, a.genero, p.sigla as siglaSede, p.bandeira as bandeiraSede, a.dono, a.dono as idDonoPais,
                            (SELECT COUNT(*) FROM jogos_clube jc WHERE jc.competicao_id = a.id AND jc.simulador_interno = 1 AND (jc.status = 1 OR jc.timeA_gols IS NOT NULL)) as jogos_simulados,
                            0 as is_agrupada, 0 as id_competicao_1, 0 as id_competicao_2
                        FROM " . $this->table_name . " a
                        LEFT JOIN paises p ON a.sede = p.id
                        LEFT JOIN federacoes f ON a.federacao = f.id
                        UNION ALL
                        SELECT
                            ca.id, ca.nome, '0.png' as logo, NULL as trofeu, 99 as tipo, 'Tabela Acumulada' as federacao, 0 as idFederacao, 0 as idSede, '-' as sede, '' as ano, 0 as genero, '' as siglaSede, '' as bandeiraSede, ca.dono, ca.dono as idDonoPais,
                            0 as jogos_simulados,
                            1 as is_agrupada, ca.id_competicao_1, ca.id_competicao_2
                        FROM competicoes_agrupadas ca
                     ) t1 WHERE Nome LIKE ? ORDER BY is_agrupada DESC, Nome ASC LIMIT 150";

			$stmt = $this->conn->prepare( $query );
			$item_pesquisado = "%" . $item_pesquisado . "%";
			
			$stmt->bindParam(1, $item_pesquisado);

			$stmt->execute();

			return $stmt;
		} else {
			$dono = htmlspecialchars(strip_tags($dono));
			$query = "SELECT * FROM (
                        SELECT
                            a.id, a.nome, a.logo, a.trofeu, a.tipo, f.nome as federacao, f.id as idFederacao, p.id as idSede, p.nome as sede, a.ano, a.genero, p.sigla as siglaSede, p.bandeira as bandeiraSede, a.dono, a.dono as idDonoPais,
                            (SELECT COUNT(*) FROM jogos_clube jc WHERE jc.competicao_id = a.id AND jc.simulador_interno = 1 AND (jc.status = 1 OR jc.timeA_gols IS NOT NULL)) as jogos_simulados,
                            0 as is_agrupada, 0 as id_competicao_1, 0 as id_competicao_2
                        FROM " . $this->table_name . " a
                        LEFT JOIN paises p ON a.sede = p.id
                        LEFT JOIN federacoes f ON a.federacao = f.id
                        UNION ALL
                        SELECT
                            ca.id, ca.nome, '0.png' as logo, NULL as trofeu, 99 as tipo, 'Tabela Acumulada' as federacao, 0 as idFederacao, 0 as idSede, '-' as sede, '' as ano, 0 as genero, '' as siglaSede, '' as bandeiraSede, ca.dono, ca.dono as idDonoPais,
                            0 as jogos_simulados,
                            1 as is_agrupada, ca.id_competicao_1, ca.id_competicao_2
                        FROM competicoes_agrupadas ca
                     ) t1 WHERE dono = ? AND Nome LIKE ? ORDER BY is_agrupada DESC, Nome ASC LIMIT 150";

			$stmt = $this->conn->prepare( $query );
			$item_pesquisado = "%" . $item_pesquisado . "%";
			
			$stmt->bindParam(1, $dono);
			$stmt->bindParam(2, $item_pesquisado);

			$stmt->execute();

			return $stmt;
		}
    }

    function salvarCompeticaoAgrupada($nome, $idComp1, $idComp2, $dono) {
        $nome = trim(strip_tags($nome));
        $idComp1 = (int)$idComp1;
        $idComp2 = (int)$idComp2;
        $dono = (int)$dono;

        if ($nome === '' || $idComp1 <= 0 || $idComp2 <= 0) {
            return false;
        }

        $stmt = $this->conn->prepare("INSERT INTO competicoes_agrupadas (nome, id_competicao_1, id_competicao_2, dono) VALUES (:nome, :c1, :c2, :dono)");
        return $stmt->execute([
            ':nome' => $nome,
            ':c1' => $idComp1,
            ':c2' => $idComp2,
            ':dono' => $dono
        ]);
    }

    function excluirCompeticaoAgrupada($idAgrupada, $dono, $isAdmin = false) {
        $idAgrupada = (int)$idAgrupada;
        if ($idAgrupada <= 0) return false;

        if ($isAdmin) {
            $stmt = $this->conn->prepare("DELETE FROM competicoes_agrupadas WHERE id = :id");
            return $stmt->execute([':id' => $idAgrupada]);
        } else {
            $stmt = $this->conn->prepare("DELETE FROM competicoes_agrupadas WHERE id = :id AND dono = :dono");
            return $stmt->execute([':id' => $idAgrupada, ':dono' => $dono]);
        }
    }


    function alterar($id,$nome,$sede,$ano,$federacao,$logo = null, $tipo = null, $trofeu = null){

        $id = htmlspecialchars(strip_tags($id));
        $nome = htmlspecialchars(strip_tags($nome));
        $sede = htmlspecialchars(strip_tags($sede));
        $ano = htmlspecialchars(strip_tags($ano));
		$federacao = htmlspecialchars(strip_tags($federacao));
        $logo = ($logo !== null && $logo !== '') ? htmlspecialchars(strip_tags((string)$logo)) : null;
        $trofeu = ($trofeu !== null && $trofeu !== '') ? htmlspecialchars(strip_tags((string)$trofeu)) : null;

        $subquery = "";
        if($logo != null){
            $subquery .= ", logo=:logo";
        }
        if($trofeu != null){
            $subquery .= ", trofeu=:trofeu";
        }
        if($tipo !== null){
            $subquery .= ", tipo=:tipo";
        }

        $query = "UPDATE " . $this->table_name . " SET nome=:nome, sede=:sede, federacao=:federacao, ano=:ano ".$subquery." WHERE id=:id";
        $stmt = $this->conn->prepare( $query );

        $stmt->bindParam(":nome", $nome);
        $stmt->bindParam(":sede", $sede);
        $stmt->bindParam(":ano", $ano);
		$stmt->bindParam(":federacao", $federacao);
        if($logo != null){
            $stmt->bindParam(":logo", $logo);
        }
        if($trofeu != null){
            $stmt->bindParam(":trofeu", $trofeu);
        }
        if($tipo !== null){
            $tipo = intval($tipo);
            $stmt->bindParam(":tipo", $tipo);
        }
        $stmt->bindParam(":id", $id);

        if($stmt->execute()){
            return true;
        } else {
            return false;
        }

    }
	
	
	    function readInfo($id){

        $id = intval($id);

		$query = "SELECT
					a.nome, a.ano, a.tipo, a.sede as sedeId, f.nome as federacao, p.bandeira as sede, p.nome as sedeNome, a.logo, a.trofeu, a.genero, f.id as federacaoId, a.dono, a.id_liga, l.nome as ligaNome, l.logo as ligaLogo, l.tier as ligaTier, o.numero_times as total_times, 
					(SELECT COUNT(DISTINCT codigo_time) FROM competicao_times WHERE id_competicao = a.id AND has_team = '1') as times_inseridos     
				FROM
					" . $this->table_name . " a
				LEFT JOIN federacoes f 
					ON f.id = a.federacao
				LEFT JOIN paises p
					ON p.id = a.sede 
				LEFT JOIN liga l
					ON l.id = a.id_liga
				LEFT JOIN competicao_opcoes o ON o.id_competicao = a.id  
				WHERE
					a.id = :id";

		$stmt = $this->conn->prepare( $query );
		$stmt->bindParam(':id', $id, PDO::PARAM_INT);
		$stmt->execute();
		$info = $stmt->fetch(PDO::FETCH_ASSOC);

		// Fallback: se times_inseridos for 0, verificar contagem de clubes no arquivo SQLite da competição
		if(isset($info['times_inseridos']) && intval($info['times_inseridos']) == 0){
			$docRoot = (!empty($_SERVER['DOCUMENT_ROOT'])) ? $_SERVER['DOCUMENT_ROOT'] : dirname(__DIR__);
			$db3File = $docRoot."/competicoes/databases/".$id."-database.db3";
			if(file_exists($db3File)){
				try {
					include_once($docRoot."/config/sqliteDatabase.php");
					$sqliteDb = new SQLiteDatabase();
					$sqliteDb->fileName = $db3File;
					$sdb = $sqliteDb->getConnection();
					if($sdb){
						$stmtCount = $sdb->query("SELECT COUNT(*) as total FROM clube");
						if($stmtCount){
							$resCount = $stmtCount->fetch(PDO::FETCH_ASSOC);
							if($resCount && isset($resCount['total'])){
								$info['times_inseridos'] = intval($resCount['total']);
							}
						}
						$stmtCount = null;
						$sdb = null;
					}
					$sqliteDb = null;
				} catch (Exception $e) {
					// Ignora falhas no SQLite
				}
			}
		}

		return $info;
    }

	function getOptions($id){

		require_once dirname(__DIR__) . '/competicoes/formato_helper.php';
		garantirColunaConfigFormato($this->conn);

		$id = htmlspecialchars(strip_tags($id));
		$query = "SELECT
                numero_times, limite_fichas, subir_live, sorteio, golfora, finalunica, tipocompeticao, criteriodesempate, criteriodesempatefinal, suspensao, zeraramarelos, expulso_dois_amarelos, alteracoeselenco, inicioalteracoes, fimalteracoes, jogadoresadicionais, estadios_times, desempate_grupos, num_grupos, times_por_grupo, tipo_preliminar, turnos_pontos_corridos, data_inicial, max_jogos_dia, dias_semana, intervalo_rodadas, intervalo_unidade, horarios_jogos, zonas_tabela, tipo_times, campeonato_ranking, capacidade_minima_estadio, capacidade_minima_final, datas_rodadas, config_formato, pontos_vitoria, pontos_empate  
            FROM
                competicao_opcoes 
            WHERE
                id_competicao = :idComp";

		$stmt = $this->conn->prepare( $query );
		$stmt->bindParam(":idComp", $id);
		$stmt->execute();
		$options = $stmt->fetch(PDO::FETCH_ASSOC);
		return $options;
    }
	
	function alterarOpcoes($idUsuario, $numero_times, $data_limite, $subir_live, $sorteio, $gol_fora, $final_unica, $tipo_competicao, $criterio_desempate, $criterio_desempate_final, $criterio_suspensao, $zerar_amarelos, $permitir_alteracoes, $inicio_alteracoes, $fim_alteracoes, $numero_alteracoes, $id_competicao, $estadios_times = 1, $desempate_grupos = 'SG,GP,VI,CD', $num_grupos = 4, $times_por_grupo = 4, $tipo_preliminar = 1, $turnos_pontos_corridos = 2, $data_inicial = null, $max_jogos_dia = 0, $dias_semana = '', $intervalo_rodadas = 1, $horarios_jogos = '16:00', $expulso_dois_amarelos = 0, $zonas_tabela = null, $tipo_times = 0, $campeonato_ranking = 10, $capacidade_minima_estadio = 0, $capacidade_minima_final = 0, $intervalo_unidade = 'semanas', $datas_rodadas = null, $config_formato = null, $pontos_vitoria = 3, $pontos_empate = 1){
	
			require_once dirname(__DIR__) . '/competicoes/formato_helper.php';
			garantirColunaConfigFormato($this->conn);

			$idUsuario = htmlspecialchars(strip_tags($idUsuario));
			$numero_times = htmlspecialchars(strip_tags($numero_times));
			$data_limite = htmlspecialchars(strip_tags($data_limite));
			$subir_live = htmlspecialchars(strip_tags($subir_live));
			$sorteio = htmlspecialchars(strip_tags($sorteio));
			$gol_fora = htmlspecialchars(strip_tags($gol_fora));
			$final_unica = htmlspecialchars(strip_tags($final_unica));
			$tipo_competicao = htmlspecialchars(strip_tags($tipo_competicao));
			$criterio_desempate = htmlspecialchars(strip_tags($criterio_desempate));
			$criterio_desempate_final = htmlspecialchars(strip_tags($criterio_desempate_final));
			$criterio_suspensao = htmlspecialchars(strip_tags($criterio_suspensao));
			$zerar_amarelos = htmlspecialchars(strip_tags($zerar_amarelos));
			$expulso_dois_amarelos = intval($expulso_dois_amarelos);
			$permitir_alteracoes = htmlspecialchars(strip_tags($permitir_alteracoes));
			$inicio_alteracoes = htmlspecialchars(strip_tags($inicio_alteracoes));
			$fim_alteracoes = htmlspecialchars(strip_tags($fim_alteracoes));
			$numero_alteracoes = htmlspecialchars(strip_tags($numero_alteracoes));
			$estadios_times = htmlspecialchars(strip_tags($estadios_times));
			$desempate_grupos = htmlspecialchars(strip_tags($desempate_grupos));
			$num_grupos = intval($num_grupos) > 0 ? intval($num_grupos) : 4;
			$times_por_grupo = intval($times_por_grupo) > 0 ? intval($times_por_grupo) : 4;
			$tipo_preliminar = intval($tipo_preliminar);
			$turnos_pontos_corridos = (intval($turnos_pontos_corridos) >= 1 && intval($turnos_pontos_corridos) <= 4) ? intval($turnos_pontos_corridos) : 2;
			$data_inicial = !empty($data_inicial) ? htmlspecialchars(strip_tags($data_inicial)) : null;
			$max_jogos_dia = intval($max_jogos_dia) >= 0 ? intval($max_jogos_dia) : 0;
			$dias_semana = htmlspecialchars(strip_tags($dias_semana));
			$intervalo_unidade = (strtolower(trim((string)$intervalo_unidade)) === 'dias') ? 'dias' : 'semanas';
			$max_intervalo = ($intervalo_unidade === 'dias') ? 365 : 52;
			$intervalo_rodadas = intval($intervalo_rodadas);
			if ($intervalo_rodadas < 1) {
				$intervalo_rodadas = 1;
			} elseif ($intervalo_rodadas > $max_intervalo) {
				$intervalo_rodadas = $max_intervalo;
			}
			$horarios_jogos = !empty($horarios_jogos) ? htmlspecialchars(strip_tags($horarios_jogos)) : '16:00';
			$zonas_tabela = !empty($zonas_tabela) ? $zonas_tabela : null;
			$tipo_times = intval($tipo_times) === 1 ? 1 : 0;
			$campeonato_ranking = intval($campeonato_ranking) > 0 ? intval($campeonato_ranking) : 10;
			$capacidade_minima_estadio = max(0, intval($capacidade_minima_estadio));
			$capacidade_minima_final = max(0, intval($capacidade_minima_final));
			$pontos_vitoria = ($pontos_vitoria !== null && $pontos_vitoria !== '') ? max(0, min(20, intval($pontos_vitoria))) : 3;
			$pontos_empate = ($pontos_empate !== null && $pontos_empate !== '') ? max(0, min(20, intval($pontos_empate))) : 1;
			if (!empty($datas_rodadas)) {
				require_once $_SERVER['DOCUMENT_ROOT'] . '/competicoes/calendario_helper.php';
				$datas_rodadas = json_encode(normalizarDatasRodadas($datas_rodadas));
			} else {
				$datas_rodadas = null;
			}

			if($numero_alteracoes == "") $numero_alteracoes = 0;
			if($inicio_alteracoes == "") $inicio_alteracoes = null;
			if($fim_alteracoes == "") $fim_alteracoes = null;

			$id_competicao = htmlspecialchars(strip_tags($id_competicao));

			$configFormatoJson = null;
			if ($config_formato !== null) {
				$existingCfgRaw = null;
				try {
					$stEx = $this->conn->prepare("SELECT config_formato FROM competicao_opcoes WHERE id_competicao = :idComp LIMIT 1");
					$stEx->execute([':idComp' => $id_competicao]);
					$existingCfgRaw = $stEx->fetchColumn();
				} catch (\Throwable $e) {}

				$existingNorm = normalizarConfigFormato($existingCfgRaw, intval($tipo_competicao));
				$incomingArr = is_string($config_formato) ? json_decode($config_formato, true) : (is_array($config_formato) ? $config_formato : []);
				if (!is_array($incomingArr)) {
					$incomingArr = [];
				}
				if (empty($incomingArr['divisoes_times']) && !empty($existingNorm['divisoes_times'])) {
					$incomingArr['divisoes_times'] = $existingNorm['divisoes_times'];
				}
				if (empty($incomingArr['split_grupos']['T']) && empty($incomingArr['split_grupos']['R']) && (!empty($existingNorm['split_grupos']['T']) || !empty($existingNorm['split_grupos']['R']))) {
					$incomingArr['split_grupos'] = $existingNorm['split_grupos'];
				}
				$configFormatoJson = json_encode(normalizarConfigFormato($incomingArr, intval($tipo_competicao)));
			}

			$configSetSql = ($configFormatoJson !== null) ? ", config_formato=:config_formato" : "";
			
			$query = "UPDATE competicao_opcoes 
            SET
                 numero_times =:numero_times, limite_fichas=:limite_fichas, subir_live=:subir_live, sorteio=:sorteio, golfora=:golfora, finalunica=:finalunica, tipocompeticao=:tipocompeticao, criteriodesempate=:criteriodesempate, criteriodesempatefinal=:criteriodesempatefinal, suspensao=:suspensao, zeraramarelos=:zeraramarelos, expulso_dois_amarelos=:expulso_dois_amarelos, alteracoeselenco=:alteracoeselenco, inicioalteracoes=:inicioalteracoes, fimalteracoes=:fimalteracoes, jogadoresadicionais=:numeroalteracoes, estadios_times=:estadios_times, desempate_grupos=:desempate_grupos, num_grupos=:num_grupos, times_por_grupo=:times_por_grupo, tipo_preliminar=:tipo_preliminar, turnos_pontos_corridos=:turnos_pontos_corridos, data_inicial=:data_inicial, max_jogos_dia=:max_jogos_dia, dias_semana=:dias_semana, intervalo_rodadas=:intervalo_rodadas, intervalo_unidade=:intervalo_unidade, horarios_jogos=:horarios_jogos, zonas_tabela=:zonas_tabela, tipo_times=:tipo_times, campeonato_ranking=:campeonato_ranking, capacidade_minima_estadio=:capacidade_minima_estadio, capacidade_minima_final=:capacidade_minima_final, datas_rodadas=:datas_rodadas, pontos_vitoria=:pontos_vitoria, pontos_empate=:pontos_empate{$configSetSql}   
             WHERE
                id_competicao = :idComp";

		$stmt = $this->conn->prepare( $query );
		$stmt->bindParam(":idComp", $id_competicao);
		$stmt->bindParam(":numero_times", $numero_times);
		$stmt->bindParam(":limite_fichas", $data_limite);
		$stmt->bindParam(":subir_live", $subir_live);
		$stmt->bindParam(":sorteio", $sorteio);
		$stmt->bindParam(":golfora", $gol_fora);
		$stmt->bindParam(":finalunica", $final_unica);
		$stmt->bindParam(":tipocompeticao", $tipo_competicao);
		$stmt->bindParam(":criteriodesempate", $criterio_desempate);
		$stmt->bindParam(":criteriodesempatefinal", $criterio_desempate_final);
		$stmt->bindParam(":suspensao", $criterio_suspensao);
		$stmt->bindParam(":zeraramarelos", $zerar_amarelos);
		$stmt->bindParam(":expulso_dois_amarelos", $expulso_dois_amarelos);
		$stmt->bindParam(":alteracoeselenco", $permitir_alteracoes);
		$stmt->bindParam(":inicioalteracoes", $inicio_alteracoes);
		$stmt->bindParam(":fimalteracoes", $fim_alteracoes);
		$stmt->bindParam(":numeroalteracoes", $numero_alteracoes);
		$stmt->bindParam(":estadios_times", $estadios_times);
		$stmt->bindParam(":desempate_grupos", $desempate_grupos);
		$stmt->bindParam(":num_grupos", $num_grupos);
		$stmt->bindParam(":times_por_grupo", $times_por_grupo);
		$stmt->bindParam(":tipo_preliminar", $tipo_preliminar);
		$stmt->bindParam(":turnos_pontos_corridos", $turnos_pontos_corridos);
		$stmt->bindParam(":data_inicial", $data_inicial);
		$stmt->bindParam(":max_jogos_dia", $max_jogos_dia);
		$stmt->bindParam(":dias_semana", $dias_semana);
		$stmt->bindParam(":intervalo_rodadas", $intervalo_rodadas);
		$stmt->bindParam(":intervalo_unidade", $intervalo_unidade);
		$stmt->bindParam(":horarios_jogos", $horarios_jogos);
		$stmt->bindParam(":zonas_tabela", $zonas_tabela);
		$stmt->bindParam(":tipo_times", $tipo_times);
		$stmt->bindParam(":campeonato_ranking", $campeonato_ranking);
		$stmt->bindParam(":capacidade_minima_estadio", $capacidade_minima_estadio);
		$stmt->bindParam(":capacidade_minima_final", $capacidade_minima_final);
		$stmt->bindParam(":datas_rodadas", $datas_rodadas);
		$stmt->bindValue(":pontos_vitoria", $pontos_vitoria, PDO::PARAM_INT);
		$stmt->bindValue(":pontos_empate", $pontos_empate, PDO::PARAM_INT);
		if ($configFormatoJson !== null) {
			$stmt->bindParam(":config_formato", $configFormatoJson);
		}
		
		if($stmt->execute()){
			try {
				$stmtUpdJc = $this->conn->prepare("UPDATE jogos_clube SET tipo_times = :tipo_times WHERE competicao_id = :idComp");
				$stmtUpdJc->bindValue(':tipo_times', $tipo_times, PDO::PARAM_INT);
				$stmtUpdJc->bindValue(':idComp', $id_competicao, PDO::PARAM_INT);
				$stmtUpdJc->execute();
			} catch (\Throwable $e) {}
			return true;
		} else {
			return false;
		}
	}
	



	function checkOptionsFilled($id){
		
		$id = htmlspecialchars(strip_tags((string)($id ?? '')));
		
		$query = "select * from competicao_opcoes where concat(numero_times,limite_fichas,subir_live,sorteio,golfora,finalunica,tipocompeticao,criteriodesempate,
                                criteriodesempatefinal,suspensao,zeraramarelos,alteracoeselenco,jogadoresadicionais	)
								is null AND id_competicao=:id";
								
		$stmt = $this->conn->prepare( $query );
		$stmt->bindParam(":id", $id);
		
		$stmt->execute();
		$check = $stmt->fetch(PDO::FETCH_ASSOC);
		return $check;
	}
	
	function carregarListaTimes($idCompeticao){
		
		$idCompeticao = htmlspecialchars(strip_tags((string)($idCompeticao ?? '')));
		
		$query = "SELECT codigo_time, pais_time, has_team, id_time_portal, slot FROM competicao_times WHERE id_competicao = :id_competicao ORDER BY codigo_time ASC ";
        $stmt = $this->conn->prepare( $query );

        $stmt->bindParam(":id_competicao", $idCompeticao);

        $stmt->execute();
		return $stmt;
		
	}
	function carregarListaJogos($idCompeticao){
		$idCompeticao = htmlspecialchars(strip_tags((string)($idCompeticao ?? '')));
		
		$query = "SELECT j.id, j.timeA_id, j.timeB_id, j.timeA_nome, j.timeB_nome, j.timeA_gols, j.timeB_gols, j.timeA_penaltis, j.timeB_penaltis,
		                 j.data, j.competicao_id as competicao, j.estadio_id as estadio, j.neutro, j.arbitro_id as arbitro,
		                 j.fase, j.grupo, j.path, j.status, j.simulador_interno, j.subir_live,
		                 (SELECT p.dono FROM clube c LEFT JOIN paises p ON c.Pais = p.id WHERE c.ID = j.timeA_id LIMIT 1) as idDonoPais
		          FROM jogos_clube j
		          WHERE j.competicao_id = :id_competicao AND j.simulador_interno = 1
		          ORDER BY j.data ASC ";
		$stmt = $this->conn->prepare( $query );

		$stmt->bindParam(":id_competicao", $idCompeticao);

		$stmt->execute();
		return $stmt;
	}
	
	function getMatchInfo($matchId){
		$matchId = htmlspecialchars(strip_tags((string)($matchId ?? '')));
		if (empty($matchId)) {
			return false;
		}
		
		$query = "SELECT j.id, j.timeA_id, j.timeB_id, j.timeA_gols, j.timeB_gols, j.timeA_penaltis, j.timeB_penaltis,
		                 j.data, j.competicao_id as competicao, j.estadio_id as estadio, j.neutro, j.arbitro_id as arbitro,
		                 j.fase, j.grupo, j.path, j.status, j.simulador_interno, j.subir_live,
		                 COALESCE(j.timeA_nome, cA.Nome) as timeA_nome,
		                 COALESCE(j.timeB_nome, cB.Nome) as timeB_nome
		          FROM jogos_clube j
		          LEFT JOIN clube cA ON j.timeA_id = cA.ID
		          LEFT JOIN clube cB ON j.timeB_id = cB.ID
		          WHERE j.id = :id";
        $stmt = $this->conn->prepare( $query );

        $stmt->bindParam(":id", $matchId);

        $stmt->execute();
		$result = $stmt->fetch(PDO::FETCH_ASSOC);
		if ($result && !empty($result['data'])) {
			$ch = new ClubeHistorico($this->conn);
			$ids = [];
			if (!empty($result['timeA_id']) && (int)$result['timeA_id'] > 0) $ids[] = (int)$result['timeA_id'];
			if (!empty($result['timeB_id']) && (int)$result['timeB_id'] > 0) $ids[] = (int)$result['timeB_id'];
			if (!empty($ids)) {
				$mapa = $ch->carregarMapaPorClubes($ids);
				if (!empty($result['timeA_id']) && (int)$result['timeA_id'] > 0) {
					$resA = ClubeHistorico::resolverNoMapa($mapa, (int)$result['timeA_id'], $result['data'], $result['timeA_nome'] ?? '');
					$result['timeA_nome'] = $resA['nome'];
				}
				if (!empty($result['timeB_id']) && (int)$result['timeB_id'] > 0) {
					$resB = ClubeHistorico::resolverNoMapa($mapa, (int)$result['timeB_id'], $result['data'], $result['timeB_nome'] ?? '');
					$result['timeB_nome'] = $resB['nome'];
				}
			}
		}
		return $result;

	}
	
	function alterarTimePortal($id_competicao, $codigo_time, $pais_time, $id_time_portal){
		$query = "REPLACE INTO competicao_times (id_competicao, codigo_time, pais_time, id_time_portal, has_team) VALUES (:id_competicao, :codigo_time, :pais_time, :id_time_portal, '1')";
		$stmt = $this->conn->prepare($query);
		$stmt->bindParam(':id_competicao', $id_competicao);
		$stmt->bindParam(':codigo_time', $codigo_time);
		$stmt->bindParam(':pais_time', $pais_time);
		$stmt->bindParam(':id_time_portal', $id_time_portal);
		return $stmt->execute();
	}

	function alterarPaisTime($id_competicao, $codigo_time, $id_pais){
		// Busca se já existe um time portal ou se é apenas troca de país
		$query = "REPLACE INTO competicao_times (id_competicao, codigo_time, pais_time, id_time_portal, has_team) 
				  SELECT :id_competicao, :codigo_time, :id_pais, id_time_portal, has_team 
				  FROM (SELECT :id_competicao2 as id_c, :codigo_time2 as cod_t) AS tmp
				  LEFT JOIN competicao_times ON id_competicao = id_c AND codigo_time = cod_t";
		$stmt = $this->conn->prepare($query);
		$stmt->bindParam(':id_competicao', $id_competicao);
		$stmt->bindParam(':codigo_time', $codigo_time);
		$stmt->bindParam(':id_pais', $id_pais);
		$stmt->bindParam(':id_competicao2', $id_competicao);
		$stmt->bindParam(':codigo_time2', $codigo_time);
		return $stmt->execute();
	}

	function definirMesmoPaisTodos($id_competicao, $id_pais, $numero_times){
		$id_competicao = intval($id_competicao);
		$id_pais = intval($id_pais);
		$numero_times = intval($numero_times);
		
		for($cod = 1; $cod <= $numero_times; $cod++){
			// Proteção: se a vaga já possui um time escalado (has_team = 1 ou id_time_portal definido), preserva o time e não sobrescreve
			$st = $this->conn->prepare("SELECT has_team, id_time_portal FROM competicao_times WHERE id_competicao = :idComp AND codigo_time = :cod LIMIT 1");
			$st->bindParam(':idComp', $id_competicao);
			$st->bindParam(':cod', $cod);
			$st->execute();
			$row = $st->fetch(PDO::FETCH_ASSOC);
			if ($row && (!empty($row['id_time_portal']) || $row['has_team'] == '1')) {
				continue;
			}

			$this->alterarPaisTime($id_competicao, $cod, $id_pais);
		}
		return true;
	}
	
	function gravarImportacao($id_competicao, $codigo_time, $pais_time){
		// Garante que a linha existe, marca como has_team = 1 e id_time_portal = NULL
		$query = "INSERT INTO competicao_times (id_competicao, codigo_time, pais_time, id_time_portal, has_team) 
				  VALUES (:id_competicao, :codigo_time, :pais_time, NULL, '1') 
				  ON DUPLICATE KEY UPDATE pais_time = :pais_time2, id_time_portal = NULL, has_team = '1'";
		$stmt = $this->conn->prepare($query);
		$stmt->bindParam(':id_competicao', $id_competicao);
		$stmt->bindParam(':codigo_time', $codigo_time);
		$stmt->bindParam(':pais_time', $pais_time);
		$stmt->bindParam(':pais_time2', $pais_time);
		return $stmt->execute();
	}
	
	
		function lerFases(){
		
		$query = "SELECT id, nome FROM fase";
        $stmt = $this->conn->prepare( $query );

        $stmt->execute();
		return $stmt;
		
	}
	
	function inserirJogo($id_competicao,$timeA,$timeB,$fase,$arbitro,$estadio, $datetime, $neutro, $grupo = null, $dono = null, $nomeA = null, $nomeB = null, $subir_live = null, $rodada_chave = null){
		
		$id_competicao = htmlspecialchars(strip_tags($id_competicao));
		$fase = htmlspecialchars(strip_tags($fase));
		$arbitro = htmlspecialchars(strip_tags($arbitro));
		$estadio = htmlspecialchars(strip_tags($estadio));
		$datetime = htmlspecialchars(strip_tags($datetime));						
		$neutro = htmlspecialchars(strip_tags($neutro));	

		if($grupo != null){
			$grupo = htmlspecialchars(strip_tags($grupo));	
		}
		
		if($neutro == "false" || $neutro === false){
            $neutro = 0;
        } else if ($neutro == "true" || $neutro === true){
            $neutro = 1;
        }

		$timeA_id = (is_numeric($timeA) && intval($timeA) != 0) ? intval($timeA) : 0;
		$timeB_id = (is_numeric($timeB) && intval($timeB) != 0) ? intval($timeB) : 0;

		$timeA_nome = $nomeA ? htmlspecialchars(strip_tags($nomeA)) : (!is_numeric($timeA) && !empty($timeA) ? htmlspecialchars(strip_tags($timeA)) : null);
		$timeB_nome = $nomeB ? htmlspecialchars(strip_tags($nomeB)) : (!is_numeric($timeB) && !empty($timeB) ? htmlspecialchars(strip_tags($timeB)) : null);
		$rodada_chave = !empty($rodada_chave) ? substr(htmlspecialchars(strip_tags($rodada_chave)), 0, 32) : null;
		
		$query = "INSERT INTO jogos_clube (timeA_id, timeA_nome, timeB_id, timeB_nome, data, competicao_id, estadio_id, neutro, arbitro_id, fase, grupo, competicao_tipo, simulador_interno, status, subir_live, dono, tipo_times, rodada_chave) 
		          VALUES (:timeA, :nomeA, :timeB, :nomeB, :data, :competicao, :estadio, :neutro, :arbitro, :fase, :grupo, 1, 1, 0, COALESCE(:subir_live, (SELECT subir_live FROM competicao_opcoes WHERE id_competicao = :id_comp_opt LIMIT 1), 0), COALESCE(:dono, (SELECT dono FROM " . $this->table_name . " WHERE id = :competicao_dono LIMIT 1), 0), COALESCE((SELECT tipo_times FROM competicao_opcoes WHERE id_competicao = :id_comp_opt2 LIMIT 1), 0), :rodada_chave)";
        $stmt = $this->conn->prepare( $query );

        $stmt->bindParam(":timeA", $timeA_id);
        $stmt->bindParam(":nomeA", $timeA_nome);
        $stmt->bindParam(":timeB", $timeB_id);
        $stmt->bindParam(":nomeB", $timeB_nome);
		$stmt->bindParam(":data", $datetime);
		$stmt->bindParam(":competicao", $id_competicao);
		$stmt->bindParam(":id_comp_opt", $id_competicao);
		$stmt->bindParam(":id_comp_opt2", $id_competicao);
		$stmt->bindParam(":competicao_dono", $id_competicao);
		$stmt->bindParam(":estadio", $estadio);
		$stmt->bindParam(":neutro", $neutro);
		$stmt->bindParam(":arbitro", $arbitro);
		$stmt->bindParam(":fase", $fase);
		$stmt->bindParam(":grupo", $grupo);
		if ($subir_live !== null) {
			$stmt->bindValue(":subir_live", intval($subir_live), PDO::PARAM_INT);
		} else {
			$stmt->bindValue(":subir_live", null, PDO::PARAM_NULL);
		}
		$stmt->bindValue(":dono", $dono, $dono === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
		if ($rodada_chave !== null) {
			$stmt->bindValue(":rodada_chave", $rodada_chave, PDO::PARAM_STR);
		} else {
			$stmt->bindValue(":rodada_chave", null, PDO::PARAM_NULL);
		}

        if($stmt->execute()){
            return true;
        } else {
            return false;
        }
	}
	
	function getColors(){
		if (!$this->conn) return false;
		try {
			$query = "SELECT (SELECT  valor as cor1 FROM opcoes WHERE parametro = 'partidaCor1' ) as partidaCor1, (SELECT  valor as cor2 FROM opcoes WHERE parametro = 'partidaCor2') as partidaCor2, (SELECT  valor as cor3 FROM opcoes WHERE parametro = 'partidaCor3') as partidaCor3";
			$stmt = $this->conn->query($query);
			if (!$stmt) return false;
			$stmt->execute();
			$result = $stmt->fetch(PDO::FETCH_ASSOC);
			return $result ?: false;
		} catch (\Throwable $e) {
			return false;
		}
	}
	
	function uploadMatchResults($idPartida, $golsTimeA, $golsTimeB, $path, $penA = null, $penB = null){
		$idPartida = htmlspecialchars(strip_tags($idPartida));
		$golsTimeA = htmlspecialchars(strip_tags($golsTimeA));
		$golsTimeB = htmlspecialchars(strip_tags($golsTimeB));
		$path = htmlspecialchars(strip_tags($path));	

		$query = "UPDATE jogos_clube 
					SET 
						timeA_gols = :timeA_gols,
						timeB_gols = :timeB_gols,
						timeA_penaltis = :timeA_penaltis,
						timeB_penaltis = :timeB_penaltis,
						path = :path,
						status = 1 
					WHERE
						id = :id";
			
		$stmt = $this->conn->prepare( $query );

        $stmt->bindParam(":timeA_gols", $golsTimeA);
        $stmt->bindParam(":timeB_gols", $golsTimeB);
        if($penA !== null && $penA !== '' && (int)$penA >= 0) {
            $stmt->bindValue(":timeA_penaltis", (int)$penA, PDO::PARAM_INT);
        } else {
            $stmt->bindValue(":timeA_penaltis", null, PDO::PARAM_NULL);
        }
        if($penB !== null && $penB !== '' && (int)$penB >= 0) {
            $stmt->bindValue(":timeB_penaltis", (int)$penB, PDO::PARAM_INT);
        } else {
            $stmt->bindValue(":timeB_penaltis", null, PDO::PARAM_NULL);
        }
        $stmt->bindParam(":path", $path);
		$stmt->bindParam(":id", $idPartida);

        if($stmt->execute()){
            return true;
        } else {
            return false;
        }
	}

	/**
	 * Registra uma partida de competição de seleções na tabela oficial do Ranking (tabela jogos).
	 * Também preenche jogos_eventos e jogos_escalacao caso os arquivos da súmula estejam disponíveis.
	 */
	public function registrarJogoNoRanking($idPartida, $hylFile = null, $hyjFile = null, $forcarAtualizacao = false){
		$idPartida = intval($idPartida);
		if ($idPartida <= 0) return false;

		$stmt = $this->conn->prepare("
			SELECT j.*, co.tipo_times, co.campeonato_ranking, cl.nome as competicao_nome
			FROM jogos_clube j
			LEFT JOIN competicao_opcoes co ON j.competicao_id = co.id_competicao
			LEFT JOIN competicao_lista cl ON j.competicao_id = cl.id
			WHERE j.id = :id LIMIT 1
		");
		$stmt->execute([':id' => $idPartida]);
		$partida = $stmt->fetch(PDO::FETCH_ASSOC);
		if (!$partida) return false;

		// Apenas para competições de seleções (tipo_times = 1) e partidas simuladas (status = 1)
		if (intval($partida['tipo_times'] ?? 0) !== 1 || intval($partida['status'] ?? 0) !== 1) {
			return false;
		}

		$idCompeticao = intval($partida['competicao_id']);
		$timeA_id = intval($partida['timeA_id']);
		$timeB_id = intval($partida['timeB_id']);
		$timeA_nome = $partida['timeA_nome'] ?? '';
		$timeB_nome = $partida['timeB_nome'] ?? '';

		$xml = null;
		$jsonHyj = null;
		$filesLoaded = false;

		$loadMatchFiles = function() use (&$hylFile, &$hyjFile, &$xml, &$jsonHyj, &$filesLoaded, $partida, $idCompeticao) {
			if ($filesLoaded) return;
			$filesLoaded = true;

			if (!$hylFile && !empty($partida['path'])) {
				$docRoot = isset($_SERVER['DOCUMENT_ROOT']) && $_SERVER['DOCUMENT_ROOT'] !== '' ? $_SERVER['DOCUMENT_ROOT'] : dirname(__DIR__);
				$candidateHyl = $docRoot . '/' . ltrim($partida['path'], '/\\');
				if (file_exists($candidateHyl)) {
					$hylFile = $candidateHyl;
				} else {
					$stCompInfo = $this->conn->prepare("SELECT ano, nome FROM competicao_lista WHERE id = ? LIMIT 1");
					$stCompInfo->execute([$idCompeticao]);
					if ($rComp = $stCompInfo->fetch(PDO::FETCH_ASSOC)) {
						require_once $docRoot . '/competicoes/sumula_helper.php';
						$nomeComposto = sanitizarNomePastaCompeticao($rComp['ano'] . " - " . $rComp['nome']);
						$baseDirPartidas = $docRoot . "/competicoes/hexacolor/Partidas/" . $nomeComposto;
						$foundHyls = @glob($baseDirPartidas . "/*/" . $partida['path'] . ".hyl");
						if (!empty($foundHyls)) {
							$hylFile = $foundHyls[0];
						}
					}
					if (!$hylFile) {
						$foundHyls = @glob($docRoot . "/competicoes/hexacolor/Partidas/*/*/" . $partida['path'] . ".hyl");
						if (!empty($foundHyls)) {
							$hylFile = $foundHyls[0];
						}
					}
				}
			}
			if ($hylFile && !$hyjFile) {
				$candidateHyj = str_replace('.hyl', '.hyj', $hylFile);
				if (file_exists($candidateHyj)) {
					$hyjFile = $candidateHyj;
				}
			}
			if ($hylFile && file_exists($hylFile)) {
				$xml = json_decode(file_get_contents($hylFile));
			}
			if ($hyjFile && file_exists($hyjFile)) {
				$jsonHyj = json_decode(file_get_contents($hyjFile));
			}
		};

		require_once __DIR__ . '/paises.php';
		$paisObj = new Pais($this->conn);

		$resolvePaisId = function($tId, $tNome, $side) use ($idCompeticao, $paisObj, $loadMatchFiles, &$xml) {
			// 1. Se tem id de clube positivo, buscar Pais do clube
			if ($tId > 0) {
				$stClube = $this->conn->prepare("SELECT Pais FROM clube WHERE ID = ? LIMIT 1");
				$stClube->execute([$tId]);
				$pId = intval($stClube->fetchColumn());
				if ($pId > 0) return $pId;
			}
			// 2. Buscar em competicao_times
			if ($tId != 0) {
				$absCod = abs($tId);
				$stCt = $this->conn->prepare("SELECT pais_time FROM competicao_times WHERE id_competicao = ? AND (id_time_portal = ? OR codigo_time = ?) LIMIT 1");
				$stCt->execute([$idCompeticao, $tId, $absCod]);
				$pId = intval($stCt->fetchColumn());
				if ($pId > 0) return $pId;
			}
			// 3. Buscar pelo nome da partida
			if (!empty($tNome)) {
				$pId = $paisObj->idPorNomeTratado($tNome);
				if ($pId) return intval($pId);
			}
			// 4. Se tId já for ID na tabela paises
			if ($tId > 0) {
				$stP = $this->conn->prepare("SELECT id FROM paises WHERE id = ? LIMIT 1");
				$stP->execute([$tId]);
				$pId = intval($stP->fetchColumn());
				if ($pId > 0) return $pId;
			}
			// 5. Buscar pelo nome no .hyl
			$loadMatchFiles();
			$hylTeamName = ($side === 1) ? (isset($xml->time1) ? (string)$xml->time1 : '') : (isset($xml->time2) ? (string)$xml->time2 : '');
			if (!empty($hylTeamName)) {
				$pId = $paisObj->idPorNomeTratado($hylTeamName);
				if ($pId) return intval($pId);
			}
			return 0;
		};

		$paisA_id = $resolvePaisId($timeA_id, $timeA_nome, 1);
		$paisB_id = $resolvePaisId($timeB_id, $timeB_nome, 2);

		if ($paisA_id <= 0 || $paisB_id <= 0) {
			error_log("CONFUSA Ranking: Não foi possível resolver países da partida #{$idPartida} (País A: {$paisA_id}, País B: {$paisB_id})");
			return false;
		}

		// Coluna data na tabela jogos é do tipo DATE (Y-m-d)
		$dataPartida = !empty($partida['data']) ? date('Y-m-d', strtotime($partida['data'])) : date('Y-m-d');

		// Sigilo Temporal: O jogo só pode aparecer no Ranking após seu término no tempo real
		// Regulamentar: 120min (2h) | Pênaltis: 150min (2h30)
		$now = time();
		$dtMatch = !empty($partida['data']) ? strtotime($partida['data']) : $now;
		$temPenaltis = ($partida['timeA_penaltis'] !== null && $partida['timeA_penaltis'] !== '' && (int)$partida['timeA_penaltis'] >= 0 && $partida['timeB_penaltis'] !== null && $partida['timeB_penaltis'] !== '' && (int)$partida['timeB_penaltis'] >= 0);
		$durMatchSec = $temPenaltis ? (150 * 60) : (120 * 60);
		if ($now < ($dtMatch + $durMatchSec)) {
			// A partida foi simulada antecipadamente, mas ainda não aconteceu / não encerrou no horário real.
			// Caso tenha sido inserida prematuramente na tabela jogos (calculado = 0), removê-la até o término real.
			$stPrem = $this->conn->prepare("SELECT id FROM jogos WHERE timeA_id = ? AND timeB_id = ? AND data = ? AND calculado = 0 LIMIT 1");
			$stPrem->execute([$paisA_id, $paisB_id, $dataPartida]);
			$idPrem = intval($stPrem->fetchColumn());
			if ($idPrem > 0) {
				$this->conn->prepare("DELETE FROM jogos_eventos WHERE id_jogo = ?")->execute([$idPrem]);
				$this->conn->prepare("DELETE FROM jogos_escalacao WHERE id_jogo = ?")->execute([$idPrem]);
				$this->conn->prepare("DELETE FROM jogos WHERE id = ?")->execute([$idPrem]);
			}
			return false;
		}

		// Verificar se jogo já existe na tabela jogos do ranking
		$stCheck = $this->conn->prepare("SELECT id, calculado FROM jogos WHERE timeA_id = ? AND timeB_id = ? AND data = ? LIMIT 1");
		$stCheck->execute([$paisA_id, $paisB_id, $dataPartida]);
		$existingRow = $stCheck->fetch(PDO::FETCH_ASSOC);
		$idJogoRanking = $existingRow ? intval($existingRow['id']) : 0;

		if ($idJogoRanking > 0 && !$forcarAtualizacao) {
			// Jogo já sincronizado anteriormente no ranking; evita resetar calculado = 0 ou reler arquivos
			return $idJogoRanking;
		}

		// Carregar arquivos .hyl e .hyj para gravar ou atualizar súmula
		$loadMatchFiles();

		// Placar
		$golsA = isset($partida['timeA_gols']) && $partida['timeA_gols'] !== null ? intval($partida['timeA_gols']) : (isset($xml->placarTime1) ? intval($xml->placarTime1) : 0);
		$golsB = isset($partida['timeB_gols']) && $partida['timeB_gols'] !== null ? intval($partida['timeB_gols']) : (isset($xml->placarTime2) ? intval($xml->placarTime2) : 0);
		$penA = null;
		$penB = null;
		if (isset($partida['timeA_penaltis']) && $partida['timeA_penaltis'] !== null && $partida['timeA_penaltis'] !== '' && (int)$partida['timeA_penaltis'] >= 0) {
			$penA = (int)$partida['timeA_penaltis'];
			$penB = (isset($partida['timeB_penaltis']) && $partida['timeB_penaltis'] !== null && $partida['timeB_penaltis'] !== '' && (int)$partida['timeB_penaltis'] >= 0) ? (int)$partida['timeB_penaltis'] : 0;
		} elseif (!empty($xml->penaltis)) {
			$penA = (isset($xml->placarPenaltisTime1) && (int)$xml->placarPenaltisTime1 >= 0) ? (int)$xml->placarPenaltisTime1 : null;
			$penB = (isset($xml->placarPenaltisTime2) && (int)$xml->placarPenaltisTime2 >= 0) ? (int)$xml->placarPenaltisTime2 : null;
		} elseif (!empty($jsonHyj->penaltis)) {
			$penA = (isset($jsonHyj->time1->placarPenaltis) && (int)$jsonHyj->time1->placarPenaltis >= 0) ? (int)$jsonHyj->time1->placarPenaltis : null;
			$penB = (isset($jsonHyj->time2->placarPenaltis) && (int)$jsonHyj->time2->placarPenaltis >= 0) ? (int)$jsonHyj->time2->placarPenaltis : null;
		}
		if ($penA !== null && (int)$penA < 0) $penA = null;
		if ($penB !== null && (int)$penB < 0) $penB = null;
		if ($penA === null || $penB === null) {
			$penA = null;
			$penB = null;
		}

		// Campeonato do Ranking
		$campeonatoId = intval($partida['campeonato_ranking'] ?? 0);
		if ($campeonatoId <= 0) {
			$cNome = mb_strtolower($partida['competicao_nome'] ?? '');
			if (mb_strpos($cNome, 'mundial sub-20') !== false || mb_strpos($cNome, 'sub-20') !== false) {
				$campeonatoId = 13;
			} elseif (mb_strpos($cNome, 'mundial sub-18') !== false || mb_strpos($cNome, 'sub-18') !== false) {
				$campeonatoId = 12;
			} elseif (mb_strpos($cNome, 'copa do mundo') !== false) {
				$campeonatoId = 1;
			} elseif (mb_strpos($cNome, 'olimp') !== false) {
				$campeonatoId = 2;
			} elseif (mb_strpos($cNome, 'feascopa') !== false) {
				$campeonatoId = 6;
			} elseif (mb_strpos($cNome, 'três mares') !== false || mb_strpos($cNome, 'tres mares') !== false) {
				$campeonatoId = 7;
			} elseif (mb_strpos($cNome, 'távola') !== false || mb_strpos($cNome, 'tavola') !== false) {
				$campeonatoId = 8;
			} elseif (mb_strpos($cNome, 'angehait') !== false) {
				$campeonatoId = 9;
			} elseif (mb_strpos($cNome, 'confederaç') !== false || mb_strpos($cNome, 'confederac') !== false) {
				$campeonatoId = 14;
			} elseif (mb_strpos($cNome, 'eliminat') !== false) {
				$campeonatoId = 3;
			} elseif (mb_strpos($cNome, 'amistoso de base') !== false) {
				$campeonatoId = 11;
			} else {
				$campeonatoId = 10; // Amistoso
			}
		}

		$estadioNome = !empty($partida['estadio_nome']) ? $partida['estadio_nome'] : (isset($xml->estadio) ? (string)$xml->estadio : '');
		if (empty($estadioNome) && !empty($partida['estadio_id'])) {
			$stEst = $this->conn->prepare("SELECT Nome FROM estadio WHERE ID = ? LIMIT 1");
			$stEst->execute([intval($partida['estadio_id'])]);
			$estadioNome = $stEst->fetchColumn() ?: '';
		}

		$arbitroId = !empty($partida['arbitro_id']) ? intval($partida['arbitro_id']) : 0;
		if ($arbitroId <= 0 && !empty($jsonHyj->idArbitragem)) {
			$arbitroId = intval($jsonHyj->idArbitragem);
		} elseif ($arbitroId <= 0 && !empty($xml->idArbitragem)) {
			$arbitroId = intval($xml->idArbitragem);
		}
		if ($arbitroId < 0) {
			$arbitroId = 0;
		}
		$fase = isset($partida['fase']) ? intval($partida['fase']) : 0;

		if ($idJogoRanking > 0) {
			$stUpd = $this->conn->prepare("
				UPDATE jogos SET
					timeA_gols = ?, timeB_gols = ?, timeA_penaltis = ?, timeB_penaltis = ?,
					campeonato = ?, estadio = ?, cod_arbitro = ?, fase = ?
				WHERE id = ?
			");
			$stUpd->execute([$golsA, $golsB, $penA, $penB, $campeonatoId, $estadioNome, $arbitroId, $fase, $idJogoRanking]);
		} else {
			$stIns = $this->conn->prepare("
				INSERT INTO jogos (timeA_id, timeA_gols, timeB_id, timeB_gols, timeA_penaltis, timeB_penaltis, data, campeonato, calculado, estadio, cod_arbitro, fase)
				VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?)
			");
			$stIns->execute([$paisA_id, $golsA, $paisB_id, $golsB, $penA, $penB, $dataPartida, $campeonatoId, $estadioNome, $arbitroId, $fase]);
			$idJogoRanking = intval($this->conn->lastInsertId());
		}

		if ($idJogoRanking <= 0) {
			return false;
		}

		// -------------------------------------------------------------
		// Gravar eventos detalhados na tabela jogos_eventos
		// -------------------------------------------------------------
		$this->conn->prepare("DELETE FROM jogos_eventos WHERE id_jogo = ?")->execute([$idJogoRanking]);

		$stInsEv = $this->conn->prepare("
			INSERT INTO jogos_eventos (id_jogo, tempo, minutos, tipo, id_jogador, nome_jogador, id_time)
			VALUES (?, ?, ?, ?, ?, ?, ?)
		");

		$playerMap1 = [];
		$playerMap2 = [];
		if ($xml) {
			if (isset($xml->escalacaoTime1) && is_array($xml->escalacaoTime1)) {
				foreach ($xml->escalacaoTime1 as $p) {
					$pId = (int)($p->id ?? 0);
					$pNome = (string)($p->nome ?? '');
					$pPos = (string)($p->posicao ?? '');
					$playerMap1[$pId] = ['nome' => $pNome, 'posicao' => $pPos];
				}
			}
			if (isset($xml->escalacaoTime2) && is_array($xml->escalacaoTime2)) {
				foreach ($xml->escalacaoTime2 as $p) {
					$pId = (int)($p->id ?? 0);
					$pNome = (string)($p->nome ?? '');
					$pPos = (string)($p->posicao ?? '');
					$playerMap2[$pId] = ['nome' => $pNome, 'posicao' => $pPos];
				}
			}

			if (isset($xml->eventos) && is_array($xml->eventos)) {
				foreach ($xml->eventos as $ev) {
					$evArray = (array)$ev;
					$tipoEvStr = $evArray['tipoEvento'] ?? '';
					$tipoEvento = 0;
					switch ($tipoEvStr) {
						case 'gol':       $tipoEvento = 1; break;
						case 'amarelo':   $tipoEvento = 2; break;
						case 'vermelho':  $tipoEvento = 3; break;
						case 'golContra': $tipoEvento = 4; break;
					}
					$tempoRaw = isset($evArray['tempo']) ? (int)$evArray['tempo'] : 1;
					if ($tempoRaw > 4) continue; // ignora pênaltis pós-jogo

					if ($tipoEvento > 0) {
						$minuto = isset($evArray['minutos']) ? (int)$evArray['minutos'] : null;
						$tempo = $tempoRaw;
						if ($minuto !== null && $minuto > 45 && $tempo == 1) $tempo = 2;

						$tempId = (int)($evArray['idJogador'] ?? 0);
						$nomeJog = '';
						$idTm = 0;

						if (isset($playerMap1[$tempId])) {
							$nomeJog = $playerMap1[$tempId]['nome'] ?? '';
							$idTm = $paisA_id;
						} elseif (isset($playerMap2[$tempId])) {
							$nomeJog = $playerMap2[$tempId]['nome'] ?? '';
							$idTm = $paisB_id;
						} else {
							$teamNum = (int)($evArray['time'] ?? 1);
							$idTm = ($teamNum === 2) ? $paisB_id : $paisA_id;
						}

						$stInsEv->execute([
							$idJogoRanking,
							$tempo,
							$minuto,
							$tipoEvento,
							$tempId,
							mb_substr($nomeJog, 0, 40),
							$idTm
						]);
					}
				}
			}
		}

		// -------------------------------------------------------------
		// Gravar escalações na tabela jogos_escalacao
		// -------------------------------------------------------------
		$this->conn->prepare("DELETE FROM jogos_escalacao WHERE id_jogo = ?")->execute([$idJogoRanking]);

		$stPaisNomeA = $this->conn->prepare("SELECT nome FROM paises WHERE id = ?");
		$stPaisNomeA->execute([$paisA_id]);
		$nomePaisA = $stPaisNomeA->fetchColumn() ?: 'Seleção A';

		$stPaisNomeB = $this->conn->prepare("SELECT nome FROM paises WHERE id = ?");
		$stPaisNomeB->execute([$paisB_id]);
		$nomePaisB = $stPaisNomeB->fetchColumn() ?: 'Seleção B';

		$stInsEsc = $this->conn->prepare("
			INSERT INTO jogos_escalacao (id_jogo, id_time, nome_time, posicao, numero, id_jogador, nome_jogador, titular, entrada_minuto, saida_minuto)
			VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
		");

		if ($jsonHyj) {
			$timesEsc = [];
			if (isset($jsonHyj->time1)) $timesEsc[] = ['obj' => $jsonHyj->time1, 'id' => $paisA_id, 'nome' => $nomePaisA, 'hMap' => $playerMap1];
			if (isset($jsonHyj->time2)) $timesEsc[] = ['obj' => $jsonHyj->time2, 'id' => $paisB_id, 'nome' => $nomePaisB, 'hMap' => $playerMap2];

			foreach ($timesEsc as $tmGroup) {
				$tmObj = $tmGroup['obj'];
				$tmId = $tmGroup['id'];
				$tmNome = $tmGroup['nome'];
				$hMap = $tmGroup['hMap'];

				if (isset($tmObj->jogadores) && is_array($tmObj->jogadores)) {
					foreach ($tmObj->jogadores as $idx => $jg) {
						$jgId = isset($jg->idJogador) ? (int)$jg->idJogador : 0;
						$jgNome = isset($jg->nome) && !empty($jg->nome) ? $jg->nome : ($hMap[$jgId]['nome'] ?? '');
						$pos = isset($jg->posicao) && !empty($jg->posicao) ? $jg->posicao : ($hMap[$jgId]['posicao'] ?? '');
						$num = isset($jg->numero) ? (int)$jg->numero : ($idx + 1);
						$titular = ($idx < 11) ? 1 : 0;
						$entMin = isset($jg->entradaMinuto) ? (int)$jg->entradaMinuto : null;
						$saiMin = isset($jg->saidaMinuto) ? (int)$jg->saidaMinuto : null;

						$stInsEsc->execute([
							$idJogoRanking,
							$tmId,
							$tmNome,
							$pos,
							$num,
							$jgId,
							$jgNome,
							$titular,
							$entMin,
							$saiMin
						]);
					}
				}
			}
		}

		return $idJogoRanking;
	}

	/**
	 * Sincroniza partidas de competições de seleções que já foram simuladas e já encerraram no tempo real,
	 * e remove da tabela jogos qualquer partida simulada que ainda esteja sob sigilo temporal.
	 */
	public function sincronizarJogosRankingEncerrados() {
		$sincronizados = 0;
		try {
			$stmt = $this->conn->query("
				SELECT j.id
				FROM jogos_clube j
				INNER JOIN competicao_opcoes co ON j.competicao_id = co.id_competicao
				WHERE co.tipo_times = 1
				  AND j.status = 1
			");
			if ($stmt) {
				$partidas = $stmt->fetchAll(PDO::FETCH_ASSOC);
				foreach ($partidas as $p) {
					$res = $this->registrarJogoNoRanking((int)$p['id']);
					if ($res) {
						$sincronizados++;
					}
				}
			}
		} catch (\Throwable $e) {
			error_log("CONFUSA Ranking Sync Error: " . $e->getMessage());
		}
		return $sincronizados;
	}
	
	function getTeamColors($uniforme, $idTime){
		if (!$this->conn || empty($idTime)) return false;
		try {
			$idTime = htmlspecialchars(strip_tags($idTime));
			
			if($uniforme == 2){
				$query = "SELECT Uni2Cor1 as cor1, Uni2Cor2 as cor2, Uni2Cor3 as cor3 FROM clube WHERE ID = :id";
			} else {
				$query = "SELECT Uni1Cor1 as cor1, Uni1Cor2 as cor2, Uni1Cor3 as cor3 FROM clube WHERE ID = :id";
			}
			
			$stmt = $this->conn->prepare($query);
			if (!$stmt) return false;
			$stmt->bindParam(":id", $idTime);
			$stmt->execute();
			$result = $stmt->fetch(PDO::FETCH_ASSOC);
			return $result ?: false;
		} catch (\Throwable $e) {
			return false;
		}
	}
	
	function getTeamUniform($uniforme, $idTime){
		if (!$this->conn || empty($idTime)) return false;
		try {
			$idTime = htmlspecialchars(strip_tags($idTime));
			
			if($uniforme == 2){
				$query = "SELECT Uniforme2 as uniforme FROM clube WHERE ID = :id";
			} else {
				$query = "SELECT Uniforme1 as uniforme FROM clube WHERE ID = :id";
			}
			
			$stmt = $this->conn->prepare($query);
			if (!$stmt) return false;
			$stmt->bindParam(":id", $idTime);
			$stmt->execute();
			$result = $stmt->fetch(PDO::FETCH_ASSOC);
			return $result ?: false;
		} catch (\Throwable $e) {
			return false;
		}
	}
	
	function getTeamPlayers($idTime){
		if (!$this->conn || empty($idTime)) return [];
		try {
			$idTime = htmlspecialchars(strip_tags($idTime));
			
			$query = "SELECT t1.jogador as ID, j.Nome, j.Idade, j.Nivel FROM (SELECT Jogador1 as jogador FROM elenco WHERE Clube = ?
				UNION
				SELECT Jogador2 as jogador FROM elenco WHERE Clube = ?
				UNION
				SELECT Jogador3 as jogador FROM elenco WHERE Clube = ?
				UNION
				SELECT Jogador4 as jogador FROM elenco WHERE Clube = ?
				UNION
				SELECT Jogador5 as jogador FROM elenco WHERE Clube = ?
				UNION
				SELECT Jogador6 as jogador FROM elenco WHERE Clube = ?
				UNION
				SELECT Jogador7 as jogador FROM elenco WHERE Clube = ?
				UNION
				SELECT Jogador8 as jogador FROM elenco WHERE Clube = ?
				UNION
				SELECT Jogador9 as jogador FROM elenco WHERE Clube = ?
				UNION
				SELECT Jogador10 as jogador FROM elenco WHERE Clube = ?
				UNION
				SELECT Jogador11 as jogador FROM elenco WHERE Clube = ?
				UNION
				SELECT Jogador12 as jogador FROM elenco WHERE Clube = ?
				UNION
				SELECT Jogador13 as jogador FROM elenco WHERE Clube = ?
				UNION
				SELECT Jogador14 as jogador FROM elenco WHERE Clube = ?
				UNION
				SELECT Jogador15 as jogador FROM elenco WHERE Clube = ?
				UNION
				SELECT Jogador16 as jogador FROM elenco WHERE Clube = ?
				UNION
				SELECT Jogador17 as jogador FROM elenco WHERE Clube = ?
				UNION
				SELECT Jogador18 as jogador FROM elenco WHERE Clube = ?
				UNION
				SELECT Jogador19 as jogador FROM elenco WHERE Clube = ?
				UNION
				SELECT Jogador20 as jogador FROM elenco WHERE Clube = ?
				UNION
				SELECT Jogador21 as jogador FROM elenco WHERE Clube = ?
				UNION
				SELECT Jogador22 as jogador FROM elenco WHERE Clube = ?
				UNION
				SELECT Jogador23 as jogador FROM elenco WHERE Clube = ?) t1

				LEFT JOIN jogador j ON t1.jogador = j.ID";

			$stmt = $this->conn->prepare($query);
			if (!$stmt) return [];
			for($i = 1;$i <= 23; $i++){
				$stmt->bindValue($i, $idTime);
			}
			
			$stmt->execute();
			
			$listaJogadores = array();
			while ($row = $stmt->fetch(PDO::FETCH_ASSOC)){
				extract($row);
				$addArray = array("nome" => $Nome, "nivel" => $Nivel, "idade" => $Idade);
				$listaJogadores[$ID] = $addArray;
			}
			return $listaJogadores;
		} catch (\Throwable $e) {
			return [];
		}
	}
	
	function getNomeEstadio($idEstadio){
		if (!$this->conn || empty($idEstadio)) return '';
		try {
			$idEstadio = htmlspecialchars(strip_tags($idEstadio));
			
			$query = "SELECT Nome from estadio WHERE ID = :id";
			$stmt = $this->conn->prepare($query);
			if (!$stmt) return '';
			$stmt->bindParam(":id", $idEstadio);
			$stmt->execute();
			$result = $stmt->fetch(PDO::FETCH_ASSOC);
			return $result['Nome'] ?? '';
		} catch (\Throwable $e) {
			return '';
		}
	}
	function limparJogos($id_competicao){
		$id_competicao = htmlspecialchars(strip_tags($id_competicao));
		
		// 1. Limpar eventos e escalações associados aos jogos desta competição
		$querySub = "SELECT id FROM jogos_clube WHERE competicao_id = :id_comp1 AND simulador_interno = 1";
		$stmtSub = $this->conn->prepare($querySub);
		$stmtSub->bindParam(":id_comp1", $id_competicao);
		$stmtSub->execute();
		$matchIds = $stmtSub->fetchAll(PDO::FETCH_COLUMN);
		
		if(!empty($matchIds)){
			$inQuery = implode(',', array_map('intval', $matchIds));
			$this->conn->exec("DELETE FROM jogos_clube_eventos WHERE id_jogo IN ($inQuery)");
			$this->conn->exec("DELETE FROM jogos_clube_escalacao WHERE id_partida IN ($inQuery)");
		}

		// 2. Apagar os jogos da tabela unificada
		$query = "DELETE FROM jogos_clube WHERE competicao_id = :id_competicao AND simulador_interno = 1";
		$stmt = $this->conn->prepare( $query );
		$stmt->bindParam(":id_competicao", $id_competicao);
		if($stmt->execute()){
			return true;
		} else {
			return false;
		}
	}

	function getSlotInfoForVaga($idCompeticao, $vagaIndex){
		$options = $this->getOptions($idCompeticao);
		$tipo = isset($options['tipocompeticao']) ? intval($options['tipocompeticao']) : 0;
		$vagaIndex = intval($vagaIndex);
		
		if ($tipo == 0) { // Misto
			$numGroups = (isset($options['num_grupos']) && intval($options['num_grupos']) > 0) ? intval($options['num_grupos']) : 4;
			$teamsPerGroup = (isset($options['times_por_grupo']) && intval($options['times_por_grupo']) > 0) ? intval($options['times_por_grupo']) : 4;
			$capacidadeGrupos = $numGroups * $teamsPerGroup;
			$numeroTimes = isset($options['numero_times']) ? intval($options['numero_times']) : $capacidadeGrupos;
			$totalTeams = max($numeroTimes, $capacidadeGrupos);
			$excedente = $totalTeams > $capacidadeGrupos ? ($totalTeams - $capacidadeGrupos) : 0;
			$numPreliminar = $excedente * 2;
			
			if ($vagaIndex <= $numPreliminar) {
				return ['slot' => "P" . $vagaIndex, 'fase' => 1, 'grupo' => 'P'];
			} else {
				$groupVaga = $vagaIndex - $numPreliminar - 1;
				$g = intdiv($groupVaga, $teamsPerGroup);
				$k = ($groupVaga % $teamsPerGroup) + 1;
				$groupLetter = chr(65 + $g);
				return ['slot' => $groupLetter . $k, 'fase' => 2, 'grupo' => $groupLetter];
			}
		} else if ($tipo == 1) { // Mata-mata
			return ['slot' => "Slot " . $vagaIndex, 'fase' => null, 'grupo' => null];
		} else if ($tipo == 3) { // Conferências + Playoffs
			$numTimes = isset($options['numero_times']) ? max(8, intval($options['numero_times'])) : 16;
			$nPorDiv = max(2, intdiv($numTimes, 4));
			$divs = ['A', 'B', 'C', 'D'];
			$divIdx = intdiv(max(0, $vagaIndex - 1), $nPorDiv);
			$posInDiv = (($vagaIndex - 1) % $nPorDiv) + 1;
			$divLetter = isset($divs[$divIdx]) ? $divs[$divIdx] : 'D';
			return ['slot' => $divLetter . $posInDiv, 'fase' => 2, 'grupo' => null];
		} else { // Pontos corridos e Split (tipo 2 e 4)
			return ['slot' => "Slot " . $vagaIndex, 'fase' => 2, 'grupo' => null];
		}
	}

	/**
	 * Persiste a configuração de formato JSON em competicao_opcoes.config_formato.
	 *
	 * @param int $idCompeticao
	 * @param array $configArray
	 * @return bool
	 */
	function salvarConfigFormato($idCompeticao, $configArray) {
		require_once dirname(__DIR__) . '/competicoes/formato_helper.php';
		garantirColunaConfigFormato($this->conn);
		$idCompeticao = intval($idCompeticao);
		$json = json_encode($configArray);
		try {
			$stmt = $this->conn->prepare("UPDATE competicao_opcoes SET config_formato = :cfg WHERE id_competicao = :idComp");
			$stmt->bindParam(':cfg', $json);
			$stmt->bindParam(':idComp', $idCompeticao, PDO::PARAM_INT);
			return $stmt->execute();
		} catch (\Throwable $e) {
			return false;
		}
	}

	function getSlotNameForVaga($idCompeticao, $vagaIndex){
		$info = $this->getSlotInfoForVaga($idCompeticao, $vagaIndex);
		return $info ? $info['slot'] : "Slot " . $vagaIndex;
	}

	function atualizarJogosPorSlot($idCompeticao, $vagaIndex, $idTimeReal, $prevTimeId = 0){
		$idCompeticao = intval($idCompeticao);
		$vagaIndex = intval($vagaIndex);
		$idTimeReal = intval($idTimeReal);
		$prevTimeId = intval($prevTimeId);

		// Se a vaga já possui um slot explicitamente definido (ex: A3), usa definirSlotTime
		$stSlot = $this->conn->prepare("SELECT slot FROM competicao_times WHERE id_competicao = :idComp AND codigo_time = :cod LIMIT 1");
		$stSlot->bindParam(':idComp', $idCompeticao);
		$stSlot->bindParam(':cod', $vagaIndex);
		$stSlot->execute();
		$rSlot = $stSlot->fetch(PDO::FETCH_ASSOC);
		if ($rSlot && !empty($rSlot['slot'])) {
			return $this->definirSlotTime($idCompeticao, $vagaIndex, $rSlot['slot']);
		}

		$info = $this->getSlotInfoForVaga($idCompeticao, $vagaIndex);
		if (!$info) return false;
		
		$slotName = $info['slot'];
		$fase = $info['fase'];
		$grupo = $info['grupo'];
		
		$whereExtraA = "";
		$whereExtraB = "";
		if ($grupo !== null && $grupo !== '') {
			$whereExtraA = " AND (grupo = '$grupo' OR grupo IS NULL) ";
			$whereExtraB = " AND (grupo = '$grupo' OR grupo IS NULL) ";
		}
		
		if ($idTimeReal != 0) {
			$vagaAbs = abs($vagaIndex);
			$slotDefaultQuote = $this->conn->quote("Slot " . $vagaAbs);
			$vagaLabelQuote = $this->conn->quote("Vaga " . $vagaAbs);
			$vagaHashQuote = $this->conn->quote("Vaga #" . $vagaAbs);

			$slotClean = $slotName ? trim($slotName) : '';
			$slotCondA = "TRIM(timeA_nome) = $slotDefaultQuote OR TRIM(timeA_nome) = $vagaLabelQuote OR TRIM(timeA_nome) = $vagaHashQuote OR timeA_id = -$vagaAbs";
			if ($slotClean !== '') {
				$slotCleanQuote = $this->conn->quote($slotClean);
				$slotWithout = preg_replace('/^Slot\s+/i', '', $slotClean);
				$slotWithoutQuote = $this->conn->quote($slotWithout);
				$slotWithQuote = $this->conn->quote('Slot ' . $slotWithout);
				$slotCondA .= " OR TRIM(timeA_nome) = $slotCleanQuote OR TRIM(timeA_nome) = $slotWithoutQuote OR TRIM(timeA_nome) = $slotWithQuote";
			}

			$slotCondB = "TRIM(timeB_nome) = $slotDefaultQuote OR TRIM(timeB_nome) = $vagaLabelQuote OR TRIM(timeB_nome) = $vagaHashQuote OR timeB_id = -$vagaAbs";
			if ($slotClean !== '') {
				$slotCleanQuote = $this->conn->quote($slotClean);
				$slotWithout = preg_replace('/^Slot\s+/i', '', $slotClean);
				$slotWithoutQuote = $this->conn->quote($slotWithout);
				$slotWithQuote = $this->conn->quote('Slot ' . $slotWithout);
				$slotCondB .= " OR TRIM(timeB_nome) = $slotCleanQuote OR TRIM(timeB_nome) = $slotWithoutQuote OR TRIM(timeB_nome) = $slotWithQuote";
			}

			$options = $this->getOptions($idCompeticao);
			$estadios_times = isset($options['estadios_times']) ? intval($options['estadios_times']) : 1;
			$jogosParaAtualizarEstadio = [];
			$docRoot = !empty($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] : dirname(__DIR__);
			$db3File = $docRoot . "/competicoes/databases/" . $idCompeticao . "-database.db3";
			$sdbSlot = null;
			if ($estadios_times == 1 && file_exists($db3File)) {
				$liteDb = new SQLiteDatabase();
				$liteDb->fileName = $db3File;
				$sdbSlot = $liteDb->getConnection();
			}

			if ($estadios_times == 1) {
				$stCollect1 = $this->conn->query("SELECT id FROM jogos_clube WHERE competicao_id = $idCompeticao AND simulador_interno = 1 AND status = 0 AND neutro = 0 AND ($slotCondA) $whereExtraA AND (estadio_id IS NULL OR estadio_id = 0 OR timeA_id = 0 OR timeA_id < 0)");
				if ($stCollect1) {
					while ($rCol1 = $stCollect1->fetch(PDO::FETCH_ASSOC)) {
						$jogosParaAtualizarEstadio[(int)$rCol1['id']] = true;
					}
				}
			}

			// 1. Atualizar por nome do slot (placeholder) ou vaga legado
			$this->conn->exec("UPDATE jogos_clube 
			                   SET timeA_id = $idTimeReal, timeA_nome = NULL 
			                   WHERE competicao_id = $idCompeticao 
			                     AND simulador_interno = 1 
			                     AND ($slotCondA) $whereExtraA");
			                     
			$this->conn->exec("UPDATE jogos_clube 
			                   SET timeB_id = $idTimeReal, timeB_nome = NULL 
			                   WHERE competicao_id = $idCompeticao 
			                     AND simulador_interno = 1 
			                     AND ($slotCondB) $whereExtraB");

			// 2. Se estava substituindo um time anterior específico desta vaga
			if ($prevTimeId != 0 && $prevTimeId != $idTimeReal) {
				$condsReplaceA = ["timeA_id = $prevTimeId"];
				$condsReplaceB = ["timeB_id = $prevTimeId"];
				// Se prevTimeId era negativo (ex: -2959 ou time temporário antigo), limpar também a versão de sinal oposto
				$condsReplaceA[] = "timeA_id = -$prevTimeId";
				$condsReplaceB[] = "timeB_id = -$prevTimeId";

				$whereReplaceA = implode(' OR ', array_unique($condsReplaceA));
				$whereReplaceB = implode(' OR ', array_unique($condsReplaceB));

				if ($estadios_times == 1) {
					$prevEstId = 0;
					if ($sdbSlot) {
						$stPrevClube = $sdbSlot->prepare("SELECT Estadio FROM clube WHERE ID = :id LIMIT 1");
						$stPrevClube->bindValue(':id', $prevTimeId, PDO::PARAM_INT);
						$stPrevClube->execute();
						$rPrevC = $stPrevClube->fetch(PDO::FETCH_ASSOC);
						if ($rPrevC && !empty($rPrevC['Estadio'])) {
							$prevEstId = intval($rPrevC['Estadio']);
						}
					}
					$estFilter = ($prevEstId > 0) ? "(estadio_id IS NULL OR estadio_id = 0 OR estadio_id = $prevEstId)" : "(estadio_id IS NULL OR estadio_id = 0)";
					$stCollect2 = $this->conn->query("SELECT id FROM jogos_clube WHERE competicao_id = $idCompeticao AND simulador_interno = 1 AND status = 0 AND neutro = 0 AND ($whereReplaceA) $whereExtraA AND $estFilter");
					if ($stCollect2) {
						while ($rCol2 = $stCollect2->fetch(PDO::FETCH_ASSOC)) {
							$jogosParaAtualizarEstadio[(int)$rCol2['id']] = true;
						}
					}
				}

				$this->conn->exec("UPDATE jogos_clube 
				                   SET timeA_id = $idTimeReal 
				                   WHERE competicao_id = $idCompeticao 
				                     AND simulador_interno = 1 
				                     AND ($whereReplaceA) $whereExtraA");
				                     
				$this->conn->exec("UPDATE jogos_clube 
				                   SET timeB_id = $idTimeReal 
				                   WHERE competicao_id = $idCompeticao 
				                     AND simulador_interno = 1 
				                     AND ($whereReplaceB) $whereExtraB");
			}
			
			// 3. Atualizar estádios apenas dos jogos recém-preenchidos (preserva estádios editados manualmente, neutros e já simulados)
			if ($estadios_times == 1 && !empty($jogosParaAtualizarEstadio) && $sdbSlot) {
				$stClube = $sdbSlot->prepare("SELECT Estadio FROM clube WHERE ID = :id");
				$stClube->bindParam(':id', $idTimeReal);
				$stClube->execute();
				$rC = $stClube->fetch(PDO::FETCH_ASSOC);
				if ($rC && !empty($rC['Estadio'])) {
					$estId = intval($rC['Estadio']);
					$idsAtualizar = implode(',', array_map('intval', array_keys($jogosParaAtualizarEstadio)));
					$stUpdEst = $this->conn->prepare("UPDATE jogos_clube 
					                                  SET estadio_id = :estId 
					                                  WHERE id IN ($idsAtualizar)
					                                    AND status = 0 
					                                    AND neutro = 0");
					$stUpdEst->bindParam(':estId', $estId, PDO::PARAM_INT);
					$stUpdEst->execute();
				}
			}
		} else {
			// Resetando para o placeholder do slot
			if ($prevTimeId != 0) {
				$this->conn->exec("UPDATE jogos_clube 
				                   SET timeA_id = 0, timeA_nome = '$slotName' 
				                   WHERE competicao_id = $idCompeticao 
				                     AND simulador_interno = 1 
				                     AND timeA_id = $prevTimeId $whereExtraA");
				                     
				$this->conn->exec("UPDATE jogos_clube 
				                   SET timeB_id = 0, timeB_nome = '$slotName' 
				                   WHERE competicao_id = $idCompeticao 
				                     AND simulador_interno = 1 
				                     AND timeB_id = $prevTimeId $whereExtraB");
			}
		}
		
		return true;
	}

	function definirSlotTime($idCompeticao, $codigoTime, $slotName){
		$idCompeticao = intval($idCompeticao);
		$codigoTime = intval($codigoTime);
		$slotName = trim($slotName);
		
		// 1. Descobrir qual time está nesta vaga
		$st = $this->conn->prepare("SELECT pais_time, has_team, id_time_portal, slot FROM competicao_times WHERE id_competicao = :idComp AND codigo_time = :cod LIMIT 1");
		$st->bindParam(':idComp', $idCompeticao);
		$st->bindParam(':cod', $codigoTime);
		$st->execute();
		$row = $st->fetch(PDO::FETCH_ASSOC);
		if(!$row) return false;
		
		$prevSlot = trim($row['slot'] ?? '');
		$teamId = 0;
		if(!empty($row['id_time_portal']) && intval($row['id_time_portal']) > 0){
			$teamId = intval($row['id_time_portal']);
		} else if(isset($row['has_team']) && ($row['has_team'] == 1 || $row['has_team'] == '1')){
			$teamId = -1 * abs($codigoTime);
		} else {
			// Fallback: verificar se existe clube no SQLite da competição
			$db3File = (isset($_SERVER['DOCUMENT_ROOT']) && $_SERVER['DOCUMENT_ROOT'] !== '') 
				? $_SERVER['DOCUMENT_ROOT'] . "/competicoes/databases/" . $idCompeticao . "-database.db3"
				: dirname(__DIR__) . "/competicoes/databases/" . $idCompeticao . "-database.db3";
			if (file_exists($db3File)) {
				try {
					$liteDb = new SQLiteDatabase();
					$liteDb->fileName = $db3File;
					$sdb = $liteDb->getConnection();
					if ($sdb) {
						$stC = $sdb->prepare("SELECT ID FROM clube WHERE ID = :negId OR ID = :posId LIMIT 1");
						$negId = -1 * abs($codigoTime);
						$posId = abs($codigoTime);
						$stC->bindParam(':negId', $negId);
						$stC->bindParam(':posId', $posId);
						$stC->execute();
						if ($stC->fetch()) {
							$teamId = -1 * abs($codigoTime);
							$this->conn->exec("UPDATE competicao_times SET has_team = '1' WHERE id_competicao = $idCompeticao AND codigo_time = $codigoTime");
						}
					}
				} catch (\Throwable $e) {}
			}
		}
		
		// 2. Se outro time já tinha esse mesmo $slotName, desvincular o outro time desse slot
		if($slotName !== ''){
			$stClearOther = $this->conn->prepare("UPDATE competicao_times SET slot = NULL WHERE id_competicao = :idComp AND slot = :slot AND codigo_time != :cod");
			$stClearOther->bindParam(':idComp', $idCompeticao);
			$stClearOther->bindParam(':slot', $slotName);
			$stClearOther->bindParam(':cod', $codigoTime);
			$stClearOther->execute();
		}
		
		// 3. Atualizar o slot deste time na tabela competicao_times
		$newSlotVal = ($slotName === '') ? null : $slotName;
		$stUpd = $this->conn->prepare("UPDATE competicao_times SET slot = :slot WHERE id_competicao = :idComp AND codigo_time = :cod");
		$stUpd->bindParam(':slot', $newSlotVal);
		$stUpd->bindParam(':idComp', $idCompeticao);
		$stUpd->bindParam(':cod', $codigoTime);
		$stUpd->execute();
		
		// 4. Se o time tinha um slot anterior e ele mudou, restaurar o placeholder do slot anterior nos jogos
		if($prevSlot !== '' && $prevSlot !== $slotName && $teamId != 0){
			$this->conn->exec("UPDATE jogos_clube SET timeA_id = 0, timeA_nome = '$prevSlot' WHERE competicao_id = $idCompeticao AND simulador_interno = 1 AND (timeA_id = $teamId OR timeA_id = -$teamId)");
			$this->conn->exec("UPDATE jogos_clube SET timeB_id = 0, timeB_nome = '$prevSlot' WHERE competicao_id = $idCompeticao AND simulador_interno = 1 AND (timeB_id = $teamId OR timeB_id = -$teamId)");
		}
		
		// 5. Se o novo slot foi definido e temos um time, preencher os jogos com este time
		if($slotName !== '' && $teamId != 0){
			$slotWithout = trim(preg_replace('/^Slot\s+/i', '', $slotName));
			$grpLetra = null;
			$slotNumInGroup = null;

			if (preg_match('/^([A-Z])\s*(\d+)$/i', $slotWithout, $mG)) {
				$grpLetra = strtoupper($mG[1]);
				$slotNumInGroup = intval($mG[2]);
			}

			// A. Se o slot pertence a um grupo específico (ex: A3 -> Grupo A),
			// limpa esse time de qualquer jogo pertencente a outros grupos (ex: Grupo B, C, etc.)
			// para corrigir dados corrompidos por cálculos antigos.
			if ($grpLetra !== null) {
				$this->conn->exec("UPDATE jogos_clube 
				                   SET timeA_id = 0 
				                   WHERE competicao_id = $idCompeticao 
				                     AND simulador_interno = 1 
				                     AND timeA_id = $teamId 
				                     AND grupo IS NOT NULL 
				                     AND grupo != '' 
				                     AND UPPER(grupo) != '$grpLetra'");

				$this->conn->exec("UPDATE jogos_clube 
				                   SET timeB_id = 0 
				                   WHERE competicao_id = $idCompeticao 
				                     AND simulador_interno = 1 
				                     AND timeB_id = $teamId 
				                     AND grupo IS NOT NULL 
				                     AND grupo != '' 
				                     AND UPPER(grupo) != '$grpLetra'");
			}

			// B. Construir variações estritas de nome de slot/placeholder
			$candidates = [];
			if ($grpLetra !== null) {
				// Slots de grupos (ex: F4, A1) - Estrito ao identificador do grupo
				// NUNCA incluir números soltos ou índices de vagas (como 4 ou -4) que colidem com times de outras vagas!
				$candidates = [
					$slotName,
					$slotWithout,
					'Slot ' . $slotWithout,
					$grpLetra . $slotNumInGroup,
					$grpLetra . ' ' . $slotNumInGroup,
					$grpLetra . '-' . $slotNumInGroup,
					$grpLetra . '.' . $slotNumInGroup
				];
			} else {
				// Slots genéricos de mata-mata ou pontos corridos (ex: Slot 1, Slot 4)
				$candidates = [
					$slotName,
					$slotWithout,
					'Slot ' . $slotWithout,
					'Slot ' . $codigoTime
				];
			}

			$condsA = [];
			$condsB = [];
			foreach (array_unique($candidates) as $cand) {
				$candTrim = trim($cand);
				if ($candTrim === '') continue;
				$qCand = $this->conn->quote($candTrim);
				$condsA[] = "LOWER(TRIM(timeA_nome)) = LOWER($qCand)";
				$condsB[] = "LOWER(TRIM(timeB_nome)) = LOWER($qCand)";
			}

			$whereA = implode(' OR ', $condsA);
			$whereB = implode(' OR ', $condsB);

			$extraGrupo = "";
			if ($grpLetra !== null) {
				$extraGrupo = " AND (UPPER(grupo) = '$grpLetra' OR grupo IS NULL OR grupo = '')";
			}

			$options = $this->getOptions($idCompeticao);
			$estadios_times = isset($options['estadios_times']) ? intval($options['estadios_times']) : 1;
			$jogosParaAtualizarEstadioDef = [];
			if ($estadios_times == 1 && $teamId != 0) {
				$stCollectDef = $this->conn->query("SELECT id FROM jogos_clube WHERE competicao_id = $idCompeticao AND simulador_interno = 1 AND status = 0 AND neutro = 0 AND ($whereA) $extraGrupo AND (timeA_id = 0 OR timeA_id IS NULL)");
				if ($stCollectDef) {
					while ($rColDef = $stCollectDef->fetch(PDO::FETCH_ASSOC)) {
						$jogosParaAtualizarEstadioDef[(int)$rColDef['id']] = true;
					}
				}
			}

			$this->conn->exec("UPDATE jogos_clube 
			                   SET timeA_id = $teamId 
			                   WHERE competicao_id = $idCompeticao 
			                     AND simulador_interno = 1 
			                     AND ($whereA) $extraGrupo");

			$this->conn->exec("UPDATE jogos_clube 
			                   SET timeB_id = $teamId 
			                   WHERE competicao_id = $idCompeticao 
			                     AND simulador_interno = 1 
			                     AND ($whereB) $extraGrupo");
			
			// C. Atualizar estádio mandante apenas nos jogos recém-preenchidos se estadios_times == 1
			if ($estadios_times == 1 && $teamId != 0 && !empty($jogosParaAtualizarEstadioDef)) {
				$docRoot = !empty($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] : dirname(__DIR__);
				$db3File = $docRoot . "/competicoes/databases/" . $idCompeticao . "-database.db3";
				if (file_exists($db3File)) {
					$liteDb = new SQLiteDatabase();
					$liteDb->fileName = $db3File;
					$sdb = $liteDb->getConnection();
					if ($sdb) {
						$stClube = $sdb->prepare("SELECT Estadio FROM clube WHERE ID = :id");
						$stClube->bindParam(':id', $teamId);
						$stClube->execute();
						$rC = $stClube->fetch(PDO::FETCH_ASSOC);
						if ($rC && !empty($rC['Estadio'])) {
							$estId = intval($rC['Estadio']);
							$idsAtualizarDef = implode(',', array_map('intval', array_keys($jogosParaAtualizarEstadioDef)));
							$stUpdEst = $this->conn->prepare("UPDATE jogos_clube 
							                                  SET estadio_id = :estId 
							                                  WHERE id IN ($idsAtualizarDef)
							                                    AND status = 0 
							                                    AND neutro = 0");
							$stUpdEst->bindParam(':estId', $estId, PDO::PARAM_INT);
							$stUpdEst->execute();
						}
					}
				}
			}
		}
		
		return true;
	}

	function sincronizarSlotsJogos($idCompeticao){
		$idCompeticao = intval($idCompeticao);
		if($idCompeticao <= 0) return false;
		
		try {

			// Conectar ao SQLite da competição se existir para validar times temporários
			$db3File = (isset($_SERVER['DOCUMENT_ROOT']) && $_SERVER['DOCUMENT_ROOT'] !== '') 
				? $_SERVER['DOCUMENT_ROOT'] . "/competicoes/databases/" . $idCompeticao . "-database.db3"
				: dirname(__DIR__) . "/competicoes/databases/" . $idCompeticao . "-database.db3";
			$sqliteClubeIds = [];
			if (file_exists($db3File)) {
				try {
					$liteDb = new SQLiteDatabase();
					$liteDb->fileName = $db3File;
					$sdb = $liteDb->getConnection();
					if ($sdb) {
						$stC = $sdb->query("SELECT ID FROM clube");
						if ($stC) {
							while ($rC = $stC->fetch(PDO::FETCH_ASSOC)) {
								$sqliteClubeIds[intval($rC['ID'])] = true;
							}
						}
					}
				} catch (\Throwable $e) {}
			}

			$stTimes = $this->conn->prepare("SELECT codigo_time, has_team, id_time_portal, slot FROM competicao_times WHERE id_competicao = :idComp ORDER BY codigo_time ASC");
			$stTimes->bindParam(':idComp', $idCompeticao);
			$stTimes->execute();
			while($r = $stTimes->fetch(PDO::FETCH_ASSOC)){
				$cod = intval($r['codigo_time']);
				$slot = trim($r['slot'] ?? '');
				$teamId = 0;
				if(!empty($r['id_time_portal']) && intval($r['id_time_portal']) > 0){
					$teamId = intval($r['id_time_portal']);
				} else if($r['has_team'] == 1 || $r['has_team'] == '1'){
					$teamId = -1 * abs($cod);
				} else if (isset($sqliteClubeIds[-1 * abs($cod)]) || isset($sqliteClubeIds[abs($cod)])) {
					$teamId = -1 * abs($cod);
					$this->conn->exec("UPDATE competicao_times SET has_team = '1' WHERE id_competicao = $idCompeticao AND codigo_time = $cod");
				}

				if($teamId != 0 && $slot !== ''){
					$this->definirSlotTime($idCompeticao, $cod, $slot);
				}
			}

			// Sincronizar placeholders de classificacao de grupos (ex: A1, A2, B1...) caso a fase de grupos ja tenha sido concluida
			$this->resolverPlaceholdersClassificacaoGrupos($idCompeticao);

			return true;
		} catch (\Throwable $e) {
			return false;
		}
	}


	/**
	 * Calcula a classificacao dos grupos e resolve placeholders nos jogos de mata-mata (ex: A1, A2, B1...).
	 */
	function resolverPlaceholdersClassificacaoGrupos($idCompeticao) {
		$idCompeticao = (int)$idCompeticao;
		if ($idCompeticao <= 0) return false;

		// 1. Verificar se existem jogos na competicao que usam placeholders de grupos (ex: A1, A2, B1...)
		$stCheckPlaceholders = $this->conn->prepare("
			SELECT id, timeA_id, timeA_nome, timeB_id, timeB_nome, fase 
			FROM jogos_clube 
			WHERE competicao_id = :idComp 
			  AND simulador_interno = 1 
			  AND fase > 2 
			  AND (
			    (timeA_id = 0 AND timeA_nome REGEXP '^[A-Z][1-9]$') 
			    OR (timeB_id = 0 AND timeB_nome REGEXP '^[A-Z][1-9]$')
			  )
		");
		$stCheckPlaceholders->execute([':idComp' => $idCompeticao]);
		$jogosComPlaceholder = $stCheckPlaceholders->fetchAll(PDO::FETCH_ASSOC);
		if (empty($jogosComPlaceholder)) return true;

		// 2. Carregar todos os jogos da fase de grupos (fase = 2)
		require_once dirname(__DIR__) . '/competicoes/formato_helper.php';
		$optComp = $this->getOptions($idCompeticao);
		$regrasPts = extrairRegrasPontuacao($optComp);

		$stJogosGrupos = $this->conn->prepare("
			SELECT id, timeA_id, timeA_gols, timeB_id, timeB_gols, grupo, status, data 
			FROM jogos_clube 
			WHERE competicao_id = :idComp 
			  AND fase = 2 
			  AND simulador_interno = 1 
			  AND grupo IS NOT NULL 
			  AND grupo != ''
		");
		$stJogosGrupos->execute([':idComp' => $idCompeticao]);
		$jogosGrupos = $stJogosGrupos->fetchAll(PDO::FETCH_ASSOC);
		if (empty($jogosGrupos)) return false;

		// 3. Verificar se todos os jogos de grupos ja foram simulados (status = 1)
		$tabelaPorGrupo = [];
		$gruposIncompletos = [];
		foreach ($jogosGrupos as $jg) {
			$grp = strtoupper(trim($jg['grupo']));
			if ($grp === '') continue;

			if (!isset($tabelaPorGrupo[$grp])) {
				$tabelaPorGrupo[$grp] = [];
			}

			$tA = (int)$jg['timeA_id'];
			$tB = (int)$jg['timeB_id'];
			if ($tA != 0 && !isset($tabelaPorGrupo[$grp][$tA])) {
				$tabelaPorGrupo[$grp][$tA] = ['id' => $tA, 'pontos' => 0, 'vitorias' => 0, 'empates' => 0, 'derrotas' => 0, 'gp' => 0, 'gc' => 0, 'sg' => 0];
			}
			if ($tB != 0 && !isset($tabelaPorGrupo[$grp][$tB])) {
				$tabelaPorGrupo[$grp][$tB] = ['id' => $tB, 'pontos' => 0, 'vitorias' => 0, 'empates' => 0, 'derrotas' => 0, 'gp' => 0, 'gc' => 0, 'sg' => 0];
			}

			if ((int)$jg['status'] !== 1) {
				$gruposIncompletos[$grp] = true;
				continue;
			}

			$golsA = (int)$jg['timeA_gols'];
			$golsB = (int)$jg['timeB_gols'];

			if (isset($tabelaPorGrupo[$grp][$tA]) && isset($tabelaPorGrupo[$grp][$tB])) {
				$tabelaPorGrupo[$grp][$tA]['gp'] += $golsA;
				$tabelaPorGrupo[$grp][$tB]['gp'] += $golsB;
				$tabelaPorGrupo[$grp][$tA]['gc'] += $golsB;
				$tabelaPorGrupo[$grp][$tB]['gc'] += $golsA;

				if ($golsA > $golsB) {
					$tabelaPorGrupo[$grp][$tA]['pontos'] += $regrasPts['vitoria'];
					$tabelaPorGrupo[$grp][$tA]['vitorias']++;
					$tabelaPorGrupo[$grp][$tB]['derrotas']++;
				} elseif ($golsB > $golsA) {
					$tabelaPorGrupo[$grp][$tB]['pontos'] += $regrasPts['vitoria'];
					$tabelaPorGrupo[$grp][$tB]['vitorias']++;
					$tabelaPorGrupo[$grp][$tA]['derrotas']++;
				} else {
					$tabelaPorGrupo[$grp][$tA]['pontos'] += $regrasPts['empate'];
					$tabelaPorGrupo[$grp][$tB]['pontos'] += $regrasPts['empate'];
					$tabelaPorGrupo[$grp][$tA]['empates']++;
					$tabelaPorGrupo[$grp][$tB]['empates']++;
				}
			}
		}

		// 4. Ordenar cada grupo concluido e mapear as posicoes (ex: A1 => timeId, A2 => timeId)
		$mapaClassificados = [];
		foreach ($tabelaPorGrupo as $grp => $timesDoGrupo) {
			if (isset($gruposIncompletos[$grp])) {
				continue;
			}

			foreach ($timesDoGrupo as $idC => $d) {
				$timesDoGrupo[$idC]['sg'] = $timesDoGrupo[$idC]['gp'] - $timesDoGrupo[$idC]['gc'];
			}

			usort($timesDoGrupo, function($a, $b) {
				if ($a['pontos'] != $b['pontos']) return $b['pontos'] - $a['pontos'];
				if ($a['vitorias'] != $b['vitorias']) return $b['vitorias'] - $a['vitorias'];
				if ($a['sg'] != $b['sg']) return $b['sg'] - $a['sg'];
				return $b['gp'] - $a['gp'];
			});

			foreach (array_values($timesDoGrupo) as $posIdx => $tClassif) {
				$posNum = $posIdx + 1;
				$placeholderCode = $grp . $posNum;
				$mapaClassificados[$placeholderCode] = (int)$tClassif['id'];
			}
		}

		if (empty($mapaClassificados)) return true;

		// 5. Atualizar os jogos de mata-mata que contem esses placeholders
		foreach ($jogosComPlaceholder as $jg) {
			$jId = (int)$jg['id'];
			$pA = strtoupper(trim($jg['timeA_nome'] ?? ''));
			$pB = strtoupper(trim($jg['timeB_nome'] ?? ''));

			if ((int)$jg['timeA_id'] == 0 && isset($mapaClassificados[$pA])) {
				$realIdA = $mapaClassificados[$pA];
				$stUpdA = $this->conn->prepare("UPDATE jogos_clube SET timeA_id = :tA WHERE id = :id");
				$stUpdA->execute([':tA' => $realIdA, ':id' => $jId]);
			}

			if ((int)$jg['timeB_id'] == 0 && isset($mapaClassificados[$pB])) {
				$realIdB = $mapaClassificados[$pB];
				$stUpdB = $this->conn->prepare("UPDATE jogos_clube SET timeB_id = :tB WHERE id = :id");
				$stUpdB->execute([':tB' => $realIdB, ':id' => $jId]);
			}
		}

		// Se todos os grupos terminaram, aplicar zeramento de cartões conforme configuração
		if (empty($gruposIncompletos)) {
			$optComp = $this->getOptions($idCompeticao);
			$zerarAmarelos = isset($optComp['zeraramarelos']) ? (int)$optComp['zeraramarelos'] : 2;
			if ($zerarAmarelos === 1) {
				$this->zerarAmarelosCompeticao($idCompeticao);
			} elseif ($zerarAmarelos === 0) {
				$stPreQuartas = $this->conn->prepare("SELECT 1 FROM jogos_clube WHERE competicao_id = :idComp AND simulador_interno = 1 AND fase IN (11, 10, 9, 3) LIMIT 1");
				$stPreQuartas->execute([':idComp' => $idCompeticao]);
				if (!$stPreQuartas->fetch()) {
					$stQuartas = $this->conn->prepare("SELECT 1 FROM jogos_clube WHERE competicao_id = :idComp AND simulador_interno = 1 AND fase = 4 LIMIT 1");
					$stQuartas->execute([':idComp' => $idCompeticao]);
					if ($stQuartas->fetch()) {
						$this->zerarAmarelosCompeticao($idCompeticao);
					}
				}
			}
		}

		return true;
	}

	/**
	 * Zera apenas os cartões amarelos acumulados na competição (preservando suspensões já ativas).
	 */
	private function zerarAmarelosCompeticao($idCompeticao) {
		$idCompeticao = (int)$idCompeticao;
		if ($idCompeticao <= 0) return;

		try {
			$this->conn->exec("ALTER TABLE competicao_suspensos ADD COLUMN amarelos_zerados_fase TINYINT(1) DEFAULT 0");
		} catch (\Throwable $e) {}

		try {
			$stmtReset = $this->conn->prepare("UPDATE competicao_suspensos SET cartoes_amarelos = 0, amarelos_zerados_fase = 1 WHERE id_competicao = :idComp AND COALESCE(amarelos_zerados_fase, 0) = 0");
			$stmtReset->execute([':idComp' => $idCompeticao]);
		} catch (\Throwable $e) {}
	}
	function isClubeAtivoNaCompeticao($idCompeticao, $idClube) {
		$idCompeticao = (int)$idCompeticao;
		$idClube = (int)$idClube;
		if ($idCompeticao <= 0 || $idClube == 0) return false;

		// 1. Se a Final (fase 8) já foi jogada, a competição encerrou para todos os times
		$stmtFinal = $this->conn->prepare("SELECT 1 FROM jogos_clube WHERE competicao_id = :idComp AND fase = 8 AND status = 1 LIMIT 1");
		$stmtFinal->execute([':idComp' => $idCompeticao]);
		if ($stmtFinal->fetch()) {
			return false;
		}

		// 2. Se o time possui qualquer partida agendada (status = 0), ele está 100% ativo
		$stmtJogosPendentes = $this->conn->prepare("
			SELECT 1 FROM jogos_clube 
			WHERE competicao_id = :idComp 
			  AND (timeA_id = :idClubeA OR timeB_id = :idClubeB) 
			  AND status = 0 
			LIMIT 1
		");
		$stmtJogosPendentes->execute([':idComp' => $idCompeticao, ':idClubeA' => $idClube, ':idClubeB' => $idClube]);
		if ($stmtJogosPendentes->fetch()) {
			return true;
		}

		// 3. Buscar todas as partidas simuladas do time nesta competição
		$stmtJogos = $this->conn->prepare("
			SELECT id, timeA_id, timeB_id, timeA_gols, timeB_gols, timeA_penaltis, timeB_penaltis, fase, status 
			FROM jogos_clube 
			WHERE competicao_id = :idComp 
			  AND (timeA_id = :idClubeA OR timeB_id = :idClubeB)
			ORDER BY fase DESC, id DESC
		");
		$stmtJogos->execute([':idComp' => $idCompeticao, ':idClubeA' => $idClube, ':idClubeB' => $idClube]);
		$jogos = $stmtJogos->fetchAll(PDO::FETCH_ASSOC);

		if (empty($jogos)) {
			// Verificar se o clube/seleção realmente participa desta competição
			if ($idClube > 0) {
				$stmtInscrito = $this->conn->prepare("SELECT 1 FROM competicao_times WHERE id_competicao = :idComp AND id_time_portal = :idClube LIMIT 1");
				$stmtInscrito->execute([':idComp' => $idCompeticao, ':idClube' => $idClube]);
			} else {
				$stmtInscrito = $this->conn->prepare("SELECT 1 FROM competicao_times WHERE id_competicao = :idComp AND codigo_time = :cod AND has_team = '1' LIMIT 1");
				$stmtInscrito->execute([':idComp' => $idCompeticao, ':cod' => abs($idClube)]);
			}
			if (!$stmtInscrito->fetch()) {
				return false;
			}

			// Se a competição já possui jogos gerados, só está ativo se ainda houver jogos pendentes
			$stmtAlgumJogo = $this->conn->prepare("SELECT 1 FROM jogos_clube WHERE competicao_id = :idComp LIMIT 1");
			$stmtAlgumJogo->execute([':idComp' => $idCompeticao]);
			if ($stmtAlgumJogo->fetch()) {
				$stmtPendComp = $this->conn->prepare("SELECT 1 FROM jogos_clube WHERE competicao_id = :idComp AND status = 0 LIMIT 1");
				$stmtPendComp->execute([':idComp' => $idCompeticao]);
				return (bool)$stmtPendComp->fetch();
			}

			return true;
		}

		// Identificar a maior fase disputada pelo clube
		$maiorFase = 0;
		foreach ($jogos as $j) {
			if ((int)$j['fase'] > $maiorFase) {
				$maiorFase = (int)$j['fase'];
			}
		}

		// Se disputou mata-mata (fase > 2)
		if ($maiorFase > 2) {
			$jogosFase = array_filter($jogos, function($j) use ($maiorFase) {
				return (int)$j['fase'] === $maiorFase;
			});

			$golsPro = 0;
			$golsContra = 0;
			$penPro = null;
			$penContra = null;
			$tevePenaltis = false;

			foreach ($jogosFase as $jf) {
				if ((int)$jf['status'] == 1) {
					$isA = ((int)$jf['timeA_id'] === $idClube);
					$golsPro += (int)($isA ? $jf['timeA_gols'] : $jf['timeB_gols']);
					$golsContra += (int)($isA ? $jf['timeB_gols'] : $jf['timeA_gols']);

					$penA = $jf['timeA_penaltis'];
					$penB = $jf['timeB_penaltis'];
					if ($penA !== null && $penA !== '') {
						$tevePenaltis = true;
						$penPro = (int)($isA ? $penA : $penB);
						$penContra = (int)($isA ? $penB : $penA);
					}
				}
			}

			// Se foi eliminado no agregado ou nos pênaltis, não está mais ativo
			if ($tevePenaltis && $penPro !== null && $penContra !== null) {
				if ($penPro < $penContra) return false;
			} else {
				if ($golsPro < $golsContra) return false;
			}

			return true;
		}

		// Se a competição já avançou para o mata-mata (fase > 2) e o time não está lá
		$stmtMataMataOutros = $this->conn->prepare("SELECT 1 FROM jogos_clube WHERE competicao_id = :idComp AND fase > 2 LIMIT 1");
		$stmtMataMataOutros->execute([':idComp' => $idCompeticao]);
		if ($stmtMataMataOutros->fetch()) {
			return false;
		}

		// Se todos os jogos da competição já foram simulados e não há mais partidas pendentes
		$stmtTotalNaoJogados = $this->conn->prepare("SELECT 1 FROM jogos_clube WHERE competicao_id = :idComp AND status = 0 LIMIT 1");
		$stmtTotalNaoJogados->execute([':idComp' => $idCompeticao]);
		if (!$stmtTotalNaoJogados->fetch()) {
			return false;
		}

		return true;
	}

	/**
	 * Verifica se todos os jogos da fase de mata-mata atual foram concluídos e gera os confrontos da próxima fase.
	 */
	function verificarEAvancarMataMata($idCompeticao, $faseAtual, $forcarManual = false) {
		$idCompeticao = (int)$idCompeticao;
		$faseAtual = (int)$faseAtual;
		if ($idCompeticao <= 0 || $faseAtual <= 2) return false;

		$nextFaseMap = [
			11 => 10, // 64-avos -> 32-avos
			10 => 9,  // 32-avos -> 16-avos
			9  => 3,  // 16-avos -> Oitavas
			3  => 4,  // Oitavas -> Quartas
			4  => 5,  // Quartas -> Semifinal
			5  => 8   // Semifinal -> Final
		];

		if (!isset($nextFaseMap[$faseAtual])) return false;
		$proximaFase = $nextFaseMap[$faseAtual];

		// 1. Verificar se já existem jogos criados para a próxima fase
		$stmtJaExiste = $this->conn->prepare("SELECT 1 FROM jogos_clube WHERE competicao_id = :idComp AND fase = :proxFase AND simulador_interno = 1 LIMIT 1");
		$stmtJaExiste->execute([':idComp' => $idCompeticao, ':proxFase' => $proximaFase]);
		if ($stmtJaExiste->fetch()) {
			return false; // Próxima fase já foi criada
		}

		// 2. Carregar todos os jogos da fase atual
		$stmtJogosFase = $this->conn->prepare("SELECT * FROM jogos_clube WHERE competicao_id = :idComp AND fase = :fase AND simulador_interno = 1 ORDER BY id ASC");
		$stmtJogosFase->execute([':idComp' => $idCompeticao, ':fase' => $faseAtual]);
		$jogosFase = $stmtJogosFase->fetchAll(PDO::FETCH_ASSOC);
		if (empty($jogosFase)) return false;

		// 3. Verificar se todos os jogos da fase atual já foram simulados (status = 1) e, se automático, se já terminaram no tempo real
		$now = time();
		foreach ($jogosFase as $jg) {
			if ((int)$jg['status'] !== 1) {
				return false; // Ainda há jogos não simulados na fase atual
			}
			if (!$forcarManual) {
				$dtMatch = !empty($jg['data']) ? strtotime($jg['data']) : $now;
				$temPenaltis = ($jg['timeA_penaltis'] !== null && $jg['timeB_penaltis'] !== null);
				$durMatchSec = $temPenaltis ? (150 * 60) : (120 * 60);
				if ($now < ($dtMatch + $durMatchSec)) {
					return false; // A partida ainda está acontecendo ou não encerrou no tempo real
				}
			}
		}

		// 4. Determinar vencedores de cada confronto da fase atual (suportando jogo único ou ida e volta)
		$optComp = $this->getOptions($idCompeticao);
		$tipoComp = isset($optComp['tipocompeticao']) ? intval($optComp['tipocompeticao']) : 0;
		$cfgFormato = null;
		if ($tipoComp === 3) {
			require_once dirname(__DIR__) . '/competicoes/formato_helper.php';
			$compInfo = $this->readInfo($idCompeticao);
			$cfgFormato = normalizarConfigFormato($optComp['config_formato'] ?? null, 3, $compInfo['ano'] ?? null);
			if (!$forcarManual && empty($cfgFormato['avanco_automatico'])) {
				return false;
			}
		}

		$vencedoresJogos = [];
		$confrontosFase = [];
		foreach ($jogosFase as $jg) {
			$tA = (int)$jg['timeA_id'];
			$tB = (int)$jg['timeB_id'];
			$nA = trim($jg['timeA_nome'] ?? '');
			$nB = trim($jg['timeB_nome'] ?? '');
			$keyChave = !empty($jg['grupo']) ? ('chave_' . trim($jg['grupo'])) : null;
			if (!$keyChave) {
				$minId = min($tA, $tB);
				$maxId = max($tA, $tB);
				if ($minId > 0 && $maxId > 0) {
					$keyChave = "pair_{$minId}_{$maxId}";
				} else {
					$names = [$nA, $nB];
					sort($names);
					$keyChave = "pair_names_" . implode('_', $names);
				}
			}
			$confrontosFase[$keyChave][] = $jg;
		}

		if ($tipoComp === 3) {
			uksort($confrontosFase, function($ka, $kb) {
				return intval(preg_replace('/\D+/', '', (string)$ka)) - intval(preg_replace('/\D+/', '', (string)$kb));
			});
		}

		foreach ($confrontosFase as $cKey => $cJogos) {
			$vencId = 0;
			$vencNome = null;

			if (count($cJogos) === 1) {
				$jg = $cJogos[0];
				$gA = (int)$jg['timeA_gols'];
				$gB = (int)$jg['timeB_gols'];
				$pA = $jg['timeA_penaltis'] !== null ? (int)$jg['timeA_penaltis'] : null;
				$pB = $jg['timeB_penaltis'] !== null ? (int)$jg['timeB_penaltis'] : null;

				if ($gA > $gB) {
					$vencId = (int)$jg['timeA_id'];
					$vencNome = $jg['timeA_nome'];
				} elseif ($gB > $gA) {
					$vencId = (int)$jg['timeB_id'];
					$vencNome = $jg['timeB_nome'];
				} elseif ($pA !== null && $pB !== null) {
					if ($pA > $pB) {
						$vencId = (int)$jg['timeA_id'];
						$vencNome = $jg['timeA_nome'];
					} else {
						$vencId = (int)$jg['timeB_id'];
						$vencNome = $jg['timeB_nome'];
					}
				} else {
					$vencId = (int)$jg['timeA_id'];
					$vencNome = $jg['timeA_nome'];
				}
			} else {
				// Confronto de Ida e Volta (2 partidas)
				usort($cJogos, function($a, $b) {
					$tA = strtotime($a['data'] ?? 0);
					$tB = strtotime($b['data'] ?? 0);
					if ($tA !== $tB) return $tA - $tB;
					return (int)$a['id'] - (int)$b['id'];
				});
				$j1 = $cJogos[0];
				$j2 = $cJogos[1];

				$idA = (int)$j1['timeA_id'];
				$nomeA = $j1['timeA_nome'];
				$idB = (int)$j1['timeB_id'];
				$nomeB = $j1['timeB_nome'];

				$golsA_j1 = (int)$j1['timeA_gols'];
				$golsB_j1 = (int)$j1['timeB_gols'];

				if ((int)$j2['timeA_id'] === $idB || (!empty($nomeB) && trim($j2['timeA_nome'] ?? '') === $nomeB)) {
					$golsB_j2 = (int)$j2['timeA_gols'];
					$golsA_j2 = (int)$j2['timeB_gols'];
					$penB_j2 = $j2['timeA_penaltis'] !== null ? (int)$j2['timeA_penaltis'] : null;
					$penA_j2 = $j2['timeB_penaltis'] !== null ? (int)$j2['timeB_penaltis'] : null;
				} else {
					$golsA_j2 = (int)$j2['timeA_gols'];
					$golsB_j2 = (int)$j2['timeB_gols'];
					$penA_j2 = $j2['timeA_penaltis'] !== null ? (int)$j2['timeA_penaltis'] : null;
					$penB_j2 = $j2['timeB_penaltis'] !== null ? (int)$j2['timeB_penaltis'] : null;
				}

				$totA = $golsA_j1 + $golsA_j2;
				$totB = $golsB_j1 + $golsB_j2;

				if ($totA > $totB) {
					$vencId = $idA;
					$vencNome = $nomeA;
				} elseif ($totB > $totA) {
					$vencId = $idB;
					$vencNome = $nomeB;
				} else {
					$golForaAtivo = isset($optComp['golfora']) && intval($optComp['golfora']) == 1;
					if ($golForaAtivo && $golsA_j2 !== $golsB_j1) {
						if ($golsA_j2 > $golsB_j1) {
							$vencId = $idA;
							$vencNome = $nomeA;
						} else {
							$vencId = $idB;
							$vencNome = $nomeB;
						}
					} elseif ($penA_j2 !== null && $penB_j2 !== null) {
						if ($penA_j2 > $penB_j2) {
							$vencId = $idA;
							$vencNome = $nomeA;
						} else {
							$vencId = $idB;
							$vencNome = $nomeB;
						}
					} else {
						$vencId = $idA;
						$vencNome = $nomeA;
					}
				}
			}

			// Preencher nome caso esteja vazio
			if (empty($vencNome) && $vencId > 0) {
				$stC = $this->conn->prepare("SELECT nome FROM clube WHERE id = ?");
				$stC->execute([$vencId]);
				$vencNome = $stC->fetchColumn() ?: null;
			}

			$vencedoresJogos[] = [
				'id' => $vencId,
				'nome' => $vencNome
			];
		}

		// 5. Identificar se há times de BYE (somente aplicável na primeira fase da competição de mata-mata)
		$byes = [];
		// As fases de mata-mata em ordem cronológica: 11 (64-avos), 10 (32-avos), 9 (16-avos), 3 (Oitavas), 4 (Quartas), 5 (Semi), 8 (Final)
		$stmtMinFase = $this->conn->prepare("
			SELECT fase 
			FROM jogos_clube 
			WHERE competicao_id = :idComp AND simulador_interno = 1 AND fase IN (11, 10, 9, 3, 4, 5, 8) 
			ORDER BY FIELD(fase, 11, 10, 9, 3, 4, 5, 8) ASC 
			LIMIT 1
		");
		$stmtMinFase->execute([':idComp' => $idCompeticao]);
		$minFaseRow = $stmtMinFase->fetch(PDO::FETCH_ASSOC);
		$isFirstRoundOfComp = ($minFaseRow && (int)$minFaseRow['fase'] === $faseAtual);

		if ($isFirstRoundOfComp) {
			$jogandoIds = [];
			$jogandoNomes = [];
			foreach ($jogosFase as $jg) {
				if ((int)$jg['timeA_id'] > 0) $jogandoIds[(int)$jg['timeA_id']] = true;
				if (!empty($jg['timeA_nome'])) $jogandoNomes[trim($jg['timeA_nome'])] = true;
				if ((int)$jg['timeB_id'] > 0) $jogandoIds[(int)$jg['timeB_id']] = true;
				if (!empty($jg['timeB_nome'])) $jogandoNomes[trim($jg['timeB_nome'])] = true;
			}

			// Carregar todos os participantes / slots da competição
			$assignedSlotTeams = [];
			$stTimesSlots = $this->carregarListaTimes($idCompeticao);
			while ($rSlot = $stTimesSlots->fetch(PDO::FETCH_ASSOC)) {
				$sName = !empty($rSlot['slot']) ? trim($rSlot['slot']) : ("Slot " . $rSlot['codigo_time']);
				if (!empty($rSlot['id_time_portal']) && intval($rSlot['id_time_portal']) > 0) {
					$assignedSlotTeams[$sName] = intval($rSlot['id_time_portal']);
				} else if ($rSlot['has_team'] == 1 || $rSlot['has_team'] == '1') {
					$assignedSlotTeams[$sName] = -1 * abs(intval($rSlot['codigo_time']));
				}
			}

			// Carregar clubes do SQLite caso existam
			$baseDir = dirname(__DIR__);
			$docRoot = (isset($_SERVER['DOCUMENT_ROOT']) && $_SERVER['DOCUMENT_ROOT'] !== '') ? $_SERVER['DOCUMENT_ROOT'] : $baseDir;
			$db3File = $baseDir . "/competicoes/databases/" . $idCompeticao . "-database.db3";
			if (!file_exists($db3File)) {
				$db3File = $docRoot . "/competicoes/databases/" . $idCompeticao . "-database.db3";
			}
			$clubesDb = [];
			if (file_exists($db3File)) {
				try {
					$cdb = new PDO("sqlite:" . $db3File);
					$stmtClubes = $cdb->query("SELECT ID, Nome FROM clube");
					if ($stmtClubes) {
						while ($rClube = $stmtClubes->fetch(PDO::FETCH_ASSOC)) {
							$clubesDb[(int)$rClube['ID']] = $rClube['Nome'];
						}
					}
				} catch (\Throwable $e) {}
			}

			if (!empty($assignedSlotTeams)) {
				foreach ($assignedSlotTeams as $sName => $cId) {
					$cIdInt = (int)$cId;
					$isNoJogo = false;
					if ($cIdInt > 0 && isset($jogandoIds[$cIdInt])) $isNoJogo = true;
					if (isset($jogandoNomes[$sName])) $isNoJogo = true;

					if (!$isNoJogo) {
						$nomeClube = isset($clubesDb[$cIdInt]) ? $clubesDb[$cIdInt] : $sName;
						$byes[] = [
							'id' => ($cIdInt > 0) ? $cIdInt : 0,
							'nome' => ($cIdInt > 0) ? null : $nomeClube
						];
					}
				}
			} else if (!empty($clubesDb)) {
				foreach ($clubesDb as $cId => $nomeClube) {
					if (!isset($jogandoIds[$cId])) {
						$byes[] = [
							'id' => $cId,
							'nome' => null
						];
					}
				}
			}
		}

		// 6. Montar confrontos da próxima fase
		$confrontosProximaFase = [];
		$numByes = count($byes);

		// Primeiro, parear cada BYE #i com o Vencedor do Jogo #i
		for ($i = 0; $i < $numByes; $i++) {
			$byeTeam = $byes[$i];
			$vencTeam = isset($vencedoresJogos[$i]) ? $vencedoresJogos[$i] : ['id' => 0, 'nome' => 'A definir'];
			$confrontosProximaFase[] = [
				'timeA' => $byeTeam,
				'timeB' => $vencTeam
			];
		}

		// Depois, parear os vencedores de jogos restantes entre si de 2 em 2
		for ($i = $numByes; $i < count($vencedoresJogos); $i += 2) {
			$team1 = $vencedoresJogos[$i];
			$team2 = isset($vencedoresJogos[$i+1]) ? $vencedoresJogos[$i+1] : ['id' => 0, 'nome' => 'A definir'];
			$confrontosProximaFase[] = [
				'timeA' => $team1,
				'timeB' => $team2
			];
		}

		if (empty($confrontosProximaFase)) return false;

		// No formato Conferências (tipo 3), ordenar mandos pelo melhor seed / melhor campanha
		if ($tipoComp === 3) {
			require_once dirname(__DIR__) . '/competicoes/formato_helper.php';
			$stmtReg = $this->conn->prepare("SELECT * FROM jogos_clube WHERE competicao_id = :idComp AND fase = 2 AND status = 1 AND simulador_interno = 1");
			$stmtReg->execute([':idComp' => $idCompeticao]);
			$jogosReg = $stmtReg->fetchAll(PDO::FETCH_ASSOC);
			$divMap = resolverMapaDivisoesConferencias($this->conn, $idCompeticao, $optComp, $cfgFormato);
			$regrasPtsConf = extrairRegrasPontuacao($optComp);
			$classifConf = calcularClassificacaoConferencias($jogosReg, $divMap, [], $optComp['desempate_grupos'] ?? 'SG,GP,VI,CD', $regrasPtsConf['vitoria'], $regrasPtsConf['empate']);
			$seedByTeam = $classifConf['seed_by_team'] ?? [];
			$geralRank = [];
			if (!empty($classifConf['geral'])) {
				foreach ($classifConf['geral'] as $rIdx => $gRow) {
					$geralRank[(int)$gRow['id']] = $rIdx;
				}
			}

			foreach ($confrontosProximaFase as &$confPair) {
				$id1 = (int)($confPair['timeA']['id'] ?? 0);
				$id2 = (int)($confPair['timeB']['id'] ?? 0);
				$deveTrocar = false;
				if ($proximaFase === 5) {
					$s1 = isset($seedByTeam[$id1]) ? (int)$seedByTeam[$id1] : 99;
					$s2 = isset($seedByTeam[$id2]) ? (int)$seedByTeam[$id2] : 99;
					if ($s2 < $s1) {
						$deveTrocar = true;
					} elseif ($s2 === $s1) {
						$rk1 = isset($geralRank[$id1]) ? $geralRank[$id1] : 999;
						$rk2 = isset($geralRank[$id2]) ? $geralRank[$id2] : 999;
						if ($rk2 < $rk1) {
							$deveTrocar = true;
						}
					}
				} elseif ($proximaFase === 8 && ($cfgFormato['final_mando'] ?? 'neutro') === 'melhor_seed') {
					$rk1 = isset($geralRank[$id1]) ? $geralRank[$id1] : 999;
					$rk2 = isset($geralRank[$id2]) ? $geralRank[$id2] : 999;
					if ($rk2 < $rk1) {
						$deveTrocar = true;
					}
				}
				if ($deveTrocar) {
					$tmpTeam = $confPair['timeA'];
					$confPair['timeA'] = $confPair['timeB'];
					$confPair['timeB'] = $tmpTeam;
				}
			}
			unset($confPair);
		}

		// 7. Obter estádios e árbitros para a nova fase
		$baseDir = dirname(__DIR__);
		$docRoot = (isset($_SERVER['DOCUMENT_ROOT']) && $_SERVER['DOCUMENT_ROOT'] !== '') ? $_SERVER['DOCUMENT_ROOT'] : $baseDir;
		$db3File = $baseDir . "/competicoes/databases/" . $idCompeticao . "-database.db3";
		if (!file_exists($db3File)) {
			$db3File = $docRoot . "/competicoes/databases/" . $idCompeticao . "-database.db3";
		}
		$ldb = null;
		$estadios = [];
		$arbitros = [];
		if (file_exists($db3File)) {
			try {
				$ldb = new PDO("sqlite:" . $db3File);
				$ldb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
				$stmtEst = $ldb->query("SELECT ID, Capacidade FROM estadio");
				if ($stmtEst) $estadios = $stmtEst->fetchAll(PDO::FETCH_ASSOC);
				$stmtArb = $ldb->query("SELECT ID FROM trioarbitragem");
				if (!$stmtArb) {
					$stmtArb = $ldb->query("SELECT ID FROM arbitro");
				}
				if ($stmtArb) $arbitros = $stmtArb->fetchAll(PDO::FETCH_ASSOC);
			} catch (\Throwable $e) {}
		}

		// Opções da próxima fase
		$isIdaEVolta = isset($optComp['tipo_preliminar']) && intval($optComp['tipo_preliminar']) == 1;
		$isFinalUnica = isset($optComp['finalunica']) && intval($optComp['finalunica']) == 1;
		$proximaTemVolta = ($isIdaEVolta && !($proximaFase == 8 && $isFinalUnica));
		if ($tipoComp === 3) {
			$proximaTemVolta = false; // Playoffs de Conferências sempre em jogo único
		}
		$estadiosTimes = isset($optComp['estadios_times']) ? intval($optComp['estadios_times']) : 1;
		$capGeral = isset($optComp['capacidade_minima_estadio']) ? intval($optComp['capacidade_minima_estadio']) : 0;
		$capFinal = isset($optComp['capacidade_minima_final']) ? intval($optComp['capacidade_minima_final']) : 0;
		$minCapProxFase = ($proximaFase == 8 && $capFinal > 0) ? $capFinal : $capGeral;

		$getEstadioNeutro = function(&$usedInPhase, $teamA_id = 0, $teamB_id = 0) use ($estadios, $minCapProxFase, $ldb) {
			if (empty($estadios)) return 0;
			$estadioA = 0;
			$estadioB = 0;
			if ($ldb) {
				if ($teamA_id != 0) {
					$stA = $ldb->prepare("SELECT Estadio FROM clube WHERE ID = ? LIMIT 1");
					$stA->execute([$teamA_id]);
					$estadioA = (int)$stA->fetchColumn();
				}
				if ($teamB_id != 0) {
					$stB = $ldb->prepare("SELECT Estadio FROM clube WHERE ID = ? LIMIT 1");
					$stB->execute([$teamB_id]);
					$estadioB = (int)$stB->fetchColumn();
				}
			}
			$disponiveis = [];
			foreach ($estadios as $est) {
				$eId = (int)$est['ID'];
				if ($eId > 0 && $eId != $estadioA && $eId != $estadioB) {
					$disponiveis[] = $est;
				}
			}
			if (empty($disponiveis)) {
				$disponiveis = $estadios;
			}
			if ($minCapProxFase > 0) {
				$comCap = array_filter($disponiveis, function($e) use ($minCapProxFase) {
					return (int)($e['Capacidade'] ?? 0) >= $minCapProxFase;
				});
				if (!empty($comCap)) {
					$disponiveis = array_values($comCap);
				}
			}
			$dispIds = array_map(function($e) { return (int)$e['ID']; }, $disponiveis);
			$naoUsados = array_values(array_diff($dispIds, $usedInPhase));
			$escolhido = !empty($naoUsados) ? $naoUsados[array_rand($naoUsados)] : $dispIds[array_rand($dispIds)];
			$usedInPhase[] = $escolhido;
			return $escolhido;
		};

		$getEstadioClube = function($teamId) use ($ldb) {
			if (!$ldb || empty($teamId)) return 0;
			try {
				$st = $ldb->prepare("SELECT Estadio FROM clube WHERE ID = ? LIMIT 1");
				$st->execute([$teamId]);
				return (int)$st->fetchColumn() ?: 0;
			} catch (\Throwable $e) { return 0; }
		};

		// Data inicial para a próxima fase: respeitar o intervalo configurado da competição (padrão 7 dias), ou a partir de amanhã se já tiver passado
		$intervaloVal = (isset($optComp['intervalo_rodadas']) && intval($optComp['intervalo_rodadas']) > 0) ? intval($optComp['intervalo_rodadas']) : 1;
		$intervaloUnidade = (isset($optComp['intervalo_unidade']) && strtolower(trim((string)$optComp['intervalo_unidade'])) === 'dias') ? 'dias' : 'semanas';
		$intervaloDias = ($intervaloUnidade === 'dias') ? $intervaloVal : ($intervaloVal * 7);

		$lastDate = !empty($jogosFase[count($jogosFase)-1]['data']) ? $jogosFase[count($jogosFase)-1]['data'] : date('Y-m-d H:i:s');
		$baseTimestamp = strtotime($lastDate . ' +' . $intervaloDias . ' days');
		if ($baseTimestamp < time()) {
			$baseTimestamp = strtotime('+1 day 16:00:00');
		}
		$baseDate = date('Y-m-d 16:00:00', $baseTimestamp);

		require_once dirname(__DIR__) . "/competicoes/calendario_helper.php";
		$schedulerProx = new CompetitionMatchScheduler($optComp);
		$chaveIda = $proximaFase . '_ida';
		$chaveVolta = $proximaFase . '_volta';
		$usarDataCustomIda = $schedulerProx->isCustomMode() && $schedulerProx->hasCustomDate('fase', $chaveIda);
		$usarDataCustomVolta = $schedulerProx->isCustomMode() && $schedulerProx->hasCustomDate('fase', $chaveVolta);

		if ($usarDataCustomIda) {
			$schedulerProx->startRound('fase', $chaveIda, false);
			$customIdaStr = $schedulerProx->getCustomDate('fase', $chaveIda);
			if ($customIdaStr !== null) {
				$baseDate = $customIdaStr . ' 16:00:00';
			}
		} elseif ($tipoComp === 3) {
			$optProxAuto = $optComp;
			$optProxAuto['data_inicial'] = date('Y-m-d', strtotime($baseDate));
			$schedulerProx = new CompetitionMatchScheduler($optProxAuto);
			$schedulerProx->startRound('fase', $chaveIda, false);
		}

		$usedStadiumsInPhase = [];

		// 8. Inserir os jogos da próxima fase no MariaDB (Ida)
		foreach ($confrontosProximaFase as $idxConf => $conf) {
			$tA_id = $conf['timeA']['id'];
			$tA_nome = $conf['timeA']['nome'];
			$tB_id = $conf['timeB']['id'];
			$tB_nome = $conf['timeB']['nome'];

			if ($usarDataCustomIda || $tipoComp === 3) {
				$dateMatch = $schedulerProx->getNextMatchDateTime();
			} else {
				$dateMatch = date("Y-m-d 16:00:00", strtotime($baseDate . " +" . floor($idxConf / 2) . " days"));
			}
			$arbId = count($arbitros) > 0 ? (int)$arbitros[array_rand($arbitros)]['ID'] : 0;

			if ($tipoComp === 3) {
				$mandoCasaMelhorSeed = ($proximaFase == 5) || ($proximaFase == 8 && (($cfgFormato['final_mando'] ?? 'neutro') === 'melhor_seed'));
				if ($mandoCasaMelhorSeed && $estadiosTimes == 1) {
					$estId = ($tA_id != 0) ? $getEstadioClube($tA_id) : 0;
					if (!$estId) $estId = $getEstadioNeutro($usedStadiumsInPhase, $tA_id, $tB_id);
					$neutro = "false";
				} elseif ($mandoCasaMelhorSeed) {
					$estId = $getEstadioNeutro($usedStadiumsInPhase, $tA_id, $tB_id);
					$neutro = "false";
				} else {
					$estId = $getEstadioNeutro($usedStadiumsInPhase, $tA_id, $tB_id);
					$neutro = "true";
				}
			} elseif ($proximaTemVolta && $estadiosTimes == 1) {
				$estId = ($tA_id != 0) ? $getEstadioClube($tA_id) : 0;
				if (!$estId) $estId = $getEstadioNeutro($usedStadiumsInPhase, $tA_id, $tB_id);
				$neutro = "false";
			} else {
				$estId = $getEstadioNeutro($usedStadiumsInPhase, $tA_id, $tB_id);
				$neutro = "true";
			}

			$chaveProxNum = (string)($idxConf + 1);
			$this->inserirJogo($idCompeticao, $tA_id, $tB_id, $proximaFase, $arbId, $estId, $dateMatch, $neutro, $chaveProxNum, null, $tA_nome, $tB_nome, null, 'fase_' . $chaveIda);
		}

		// Se for ida e volta, inserir jogos de VOLTA respeitando o intervalo configurado ou data personalizada
		if ($proximaTemVolta) {
			$baseDateVolta = date("Y-m-d 16:00:00", strtotime($baseDate . " +" . $intervaloDias . " days"));
			if ($usarDataCustomVolta) {
				$schedulerProx->startRound('fase', $chaveVolta, false);
			}
			$usedStadiumsInVolta = [];
			foreach ($confrontosProximaFase as $idxConf => $conf) {
				$tA_id = $conf['timeA']['id'];
				$tA_nome = $conf['timeA']['nome'];
				$tB_id = $conf['timeB']['id'];
				$tB_nome = $conf['timeB']['nome'];

				$dateMatchVolta = $usarDataCustomVolta
					? $schedulerProx->getNextMatchDateTime()
					: date("Y-m-d 16:00:00", strtotime($baseDateVolta . " +" . floor($idxConf / 2) . " days"));
				$arbId = count($arbitros) > 0 ? (int)$arbitros[array_rand($arbitros)]['ID'] : 0;

				if ($estadiosTimes == 1) {
					$estIdVolta = ($tB_id != 0) ? $getEstadioClube($tB_id) : 0;
					if (!$estIdVolta) $estIdVolta = $getEstadioNeutro($usedStadiumsInVolta, $tB_id, $tA_id);
					$neutroVolta = "false";
				} else {
					$estIdVolta = $getEstadioNeutro($usedStadiumsInVolta, $tB_id, $tA_id);
					$neutroVolta = "true";
				}

				$chaveProxNum = (string)($idxConf + 1);
				$this->inserirJogo($idCompeticao, $tB_id, $tA_id, $proximaFase, $arbId, $estIdVolta, $dateMatchVolta, $neutroVolta, $chaveProxNum, null, $tB_nome, $tA_nome, null, 'fase_' . $chaveVolta);
			}
		}

		$zerarAmarelos = isset($optComp['zeraramarelos']) ? (int)$optComp['zeraramarelos'] : 2;
		if ($zerarAmarelos === 0 && $proximaFase === 4) {
			$this->zerarAmarelosCompeticao($idCompeticao);
		}

		return true;
	}

	/**
	 * Carrega estádios e árbitros do banco SQLite da competição para agendamento de fases dinâmicas.
	 *
	 * @param int $idCompeticao
	 * @return array ['ldb' => PDO|null, 'estadios' => array, 'arbitros' => array]
	 */
	private function carregarRecursosSqliteCompeticao($idCompeticao) {
		$idCompeticao = (int)$idCompeticao;
		$baseDir = dirname(__DIR__);
		$docRoot = (isset($_SERVER['DOCUMENT_ROOT']) && $_SERVER['DOCUMENT_ROOT'] !== '') ? $_SERVER['DOCUMENT_ROOT'] : $baseDir;
		$db3File = $baseDir . "/competicoes/databases/" . $idCompeticao . "-database.db3";
		if (!file_exists($db3File)) {
			$db3File = $docRoot . "/competicoes/databases/" . $idCompeticao . "-database.db3";
		}

		$ldb = null;
		$estadios = [];
		$arbitros = [];

		if (file_exists($db3File)) {
			try {
				$ldb = new PDO("sqlite:" . $db3File);
				$ldb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
				$stmtEst = $ldb->query("SELECT ID, Capacidade FROM estadio");
				if ($stmtEst) {
					$estadios = $stmtEst->fetchAll(PDO::FETCH_ASSOC);
				}
				$stmtArb = $ldb->query("SELECT ID FROM trioarbitragem");
				if (!$stmtArb) {
					$stmtArb = $ldb->query("SELECT ID FROM arbitro");
				}
				if ($stmtArb) {
					$arbitros = $stmtArb->fetchAll(PDO::FETCH_ASSOC);
				}
			} catch (\Throwable $e) {}
		}

		return [
			'ldb' => $ldb,
			'estadios' => $estadios,
			'arbitros' => $arbitros
		];
	}

	/**
	 * Verifica e avança fases dinâmicas do formato Conferências + Playoffs (tipo 3):
	 * Temporada Regular (fase 2) -> Semifinais de Conferência (fase 4) -> Finais de Conferência (fase 5) -> Grande Final (fase 8).
	 *
	 * @param int $idCompeticao
	 * @param bool $forcarManual
	 * @return array ['advanced' => bool, 'fase_gerada' => int|null, 'jogos_criados' => int, 'error' => string|null]
	 */
	public function verificarEAvancarConferencias($idCompeticao, $forcarManual = false) {
		$idCompeticao = (int)$idCompeticao;
		if ($idCompeticao <= 0) {
			return ['advanced' => false, 'fase_gerada' => null, 'jogos_criados' => 0, 'error' => 'Competição inválida.'];
		}

		require_once dirname(__DIR__) . '/competicoes/formato_helper.php';
		require_once dirname(__DIR__) . '/competicoes/calendario_helper.php';

		$optComp = $this->getOptions($idCompeticao);
		if (!$optComp || intval($optComp['tipocompeticao'] ?? 0) !== 3) {
			return ['advanced' => false, 'fase_gerada' => null, 'jogos_criados' => 0, 'error' => 'Esta competição não usa o formato Conferências + Playoffs.'];
		}

		$compInfo = $this->readInfo($idCompeticao);
		$cfg = normalizarConfigFormato($optComp['config_formato'] ?? null, 3, $compInfo['ano'] ?? null);
		if (!$forcarManual && empty($cfg['avanco_automatico'])) {
			return ['advanced' => false, 'fase_gerada' => null, 'jogos_criados' => 0, 'error' => null];
		}

		// Verificar quais fases de playoffs já existem
		$fasesExistentes = [];
		$stF = $this->conn->prepare("SELECT DISTINCT fase FROM jogos_clube WHERE competicao_id = :idComp AND simulador_interno = 1 AND fase IN (4, 5, 8)");
		$stF->execute([':idComp' => $idCompeticao]);
		while ($rf = $stF->fetch(PDO::FETCH_ASSOC)) {
			$fasesExistentes[intval($rf['fase'])] = true;
		}

		// Etapa 1: Temporada Regular (fase 2) -> Semifinais de Conferência (fase 4)
		if (!isset($fasesExistentes[4])) {
			$stReg = $this->conn->prepare("SELECT * FROM jogos_clube WHERE competicao_id = :idComp AND simulador_interno = 1 AND fase = 2 ORDER BY data ASC, id ASC");
			$stReg->execute([':idComp' => $idCompeticao]);
			$jogosReg = $stReg->fetchAll(PDO::FETCH_ASSOC);
			if (empty($jogosReg)) {
				return ['advanced' => false, 'fase_gerada' => null, 'jogos_criados' => 0, 'error' => 'Nenhum jogo da Temporada Regular encontrado.'];
			}

			$now = time();
			foreach ($jogosReg as $jg) {
				if ((int)$jg['status'] !== 1) {
					return ['advanced' => false, 'fase_gerada' => null, 'jogos_criados' => 0, 'error' => 'Ainda há jogos pendentes na Temporada Regular.'];
				}
				if (!$forcarManual) {
					$dtMatch = !empty($jg['data']) ? strtotime($jg['data']) : $now;
					$temPen = ($jg['timeA_penaltis'] !== null && $jg['timeB_penaltis'] !== null);
					$durSec = $temPen ? (150 * 60) : (120 * 60);
					if ($now < ($dtMatch + $durSec)) {
						return ['advanced' => false, 'fase_gerada' => null, 'jogos_criados' => 0, 'error' => null];
					}
				}
			}

			$divMap = resolverMapaDivisoesConferencias($this->conn, $idCompeticao, $optComp, $cfg);
			$regrasPtsConf = extrairRegrasPontuacao($optComp);
			$classif = calcularClassificacaoConferencias($jogosReg, $divMap, [], $optComp['desempate_grupos'] ?? 'SG,GP,VI,CD', $regrasPtsConf['vitoria'], $regrasPtsConf['empate']);
			$seeds1 = $classif['seeds']['1'] ?? [];
			$seeds2 = $classif['seeds']['2'] ?? [];

			if (count($seeds1) < 4 || count($seeds2) < 4) {
				return ['advanced' => false, 'fase_gerada' => null, 'jogos_criados' => 0, 'error' => 'Não há times suficientes classificados nas duas conferências para montar os Playoffs.'];
			}

			// Pareamento preservando chaves: 1 e 2 = Conf 1 (#1x#4, #2x#3); 3 e 4 = Conf 2 (#1x#4, #2x#3)
			$confrontos = [
				['chave' => '1', 'home' => (int)$seeds1[1]['id'], 'away' => (int)$seeds1[4]['id']],
				['chave' => '2', 'home' => (int)$seeds1[2]['id'], 'away' => (int)$seeds1[3]['id']],
				['chave' => '3', 'home' => (int)$seeds2[1]['id'], 'away' => (int)$seeds2[4]['id']],
				['chave' => '4', 'home' => (int)$seeds2[2]['id'], 'away' => (int)$seeds2[3]['id']]
			];

			$recursos = $this->carregarRecursosSqliteCompeticao($idCompeticao);
			$ldb = $recursos['ldb'];
			$estadios = $recursos['estadios'];
			$arbitros = $recursos['arbitros'];
			$estadiosTimes = isset($optComp['estadios_times']) ? intval($optComp['estadios_times']) : 1;

			$intervaloVal = (isset($optComp['intervalo_rodadas']) && intval($optComp['intervalo_rodadas']) > 0) ? intval($optComp['intervalo_rodadas']) : 1;
			$intervaloUnidade = (isset($optComp['intervalo_unidade']) && strtolower(trim((string)$optComp['intervalo_unidade'])) === 'dias') ? 'dias' : 'semanas';
			$intervaloDias = ($intervaloUnidade === 'dias') ? $intervaloVal : ($intervaloVal * 7);

			$lastDate = !empty($jogosReg[count($jogosReg) - 1]['data']) ? $jogosReg[count($jogosReg) - 1]['data'] : date('Y-m-d H:i:s');
			$baseTs = strtotime($lastDate . ' +' . $intervaloDias . ' days');
			if ($baseTs < time()) {
				$baseTs = strtotime('+1 day 16:00:00');
			}

			$optSched = $optComp;
			$optSched['data_inicial'] = date('Y-m-d', $baseTs);
			$scheduler = new CompetitionMatchScheduler($optSched);
			$scheduler->startRound('fase', '4_ida', false);

			foreach ($confrontos as $cf) {
				$hId = $cf['home'];
				$aId = $cf['away'];
				$dateMatch = $scheduler->getNextMatchDateTime();
				$arbId = count($arbitros) > 0 ? (int)$arbitros[array_rand($arbitros)]['ID'] : 0;

				$estId = 0;
				if ($estadiosTimes == 1 && $ldb && $hId != 0) {
					try {
						$stEstC = $ldb->prepare("SELECT Estadio FROM clube WHERE ID = ? LIMIT 1");
						$stEstC->execute([$hId]);
						$estId = (int)$stEstC->fetchColumn();
					} catch (\Throwable $e) {}
				}
				if (!$estId && !empty($estadios)) {
					$estId = (int)$estadios[array_rand($estadios)]['ID'];
				}

				$this->inserirJogo($idCompeticao, $hId, $aId, 4, $arbId, $estId, $dateMatch, "false", $cf['chave'], null, null, null, null, 'fase_4_ida');
			}

			$zerarAmarelos = isset($optComp['zeraramarelos']) ? (int)$optComp['zeraramarelos'] : 2;
			if ($zerarAmarelos === 0 || $zerarAmarelos === 1) {
				$this->zerarAmarelosCompeticao($idCompeticao);
			}

			return ['advanced' => true, 'fase_gerada' => 4, 'jogos_criados' => 4, 'error' => null];
		}

		// Etapa 2: Semifinais de Conferência (fase 4) -> Finais de Conferência (fase 5)
		if (isset($fasesExistentes[4]) && !isset($fasesExistentes[5])) {
			$ok = $this->verificarEAvancarMataMata($idCompeticao, 4, $forcarManual);
			return [
				'advanced' => (bool)$ok,
				'fase_gerada' => $ok ? 5 : null,
				'jogos_criados' => $ok ? 2 : 0,
				'error' => $ok ? null : 'Aguardando conclusão das Semifinais de Conferência.'
			];
		}

		// Etapa 3: Finais de Conferência (fase 5) -> Grande Final (fase 8)
		if (isset($fasesExistentes[5]) && !isset($fasesExistentes[8])) {
			$ok = $this->verificarEAvancarMataMata($idCompeticao, 5, $forcarManual);
			return [
				'advanced' => (bool)$ok,
				'fase_gerada' => $ok ? 8 : null,
				'jogos_criados' => $ok ? 1 : 0,
				'error' => $ok ? null : 'Aguardando conclusão das Finais de Conferência.'
			];
		}

		return ['advanced' => false, 'fase_gerada' => null, 'jogos_criados' => 0, 'error' => 'Os Playoffs já estão completos.'];
	}

	/**
	 * Verifica e gera a 2ª Fase (Split: Grupo do Título 'T' e Grupo do Rebaixamento 'R')
	 * para competições do tipo 4 (Pontos Corridos com Split).
	 *
	 * @param int $idCompeticao
	 * @param bool $forcarManual
	 * @return array ['advanced' => bool, 'jogos_criados' => int, 'error' => string|null]
	 */
	public function verificarEAvancarSplit($idCompeticao, $forcarManual = false) {
		$idCompeticao = (int)$idCompeticao;
		if ($idCompeticao <= 0) {
			return ['advanced' => false, 'jogos_criados' => 0, 'error' => 'Competição inválida.'];
		}

		require_once dirname(__DIR__) . '/competicoes/formato_helper.php';
		require_once dirname(__DIR__) . '/competicoes/calendario_helper.php';

		$optComp = $this->getOptions($idCompeticao);
		if (!$optComp || intval($optComp['tipocompeticao'] ?? 0) !== 4) {
			return ['advanced' => false, 'jogos_criados' => 0, 'error' => 'Esta competição não usa o formato Pontos Corridos com Split.'];
		}

		$compInfo = $this->readInfo($idCompeticao);
		$cfg = normalizarConfigFormato($optComp['config_formato'] ?? null, 4, $compInfo['ano'] ?? null);
		if (!$forcarManual && empty($cfg['avanco_automatico'])) {
			return ['advanced' => false, 'jogos_criados' => 0, 'error' => null];
		}

		// 1. Verificar se o Split já foi gerado
		$stJaSplit = $this->conn->prepare("SELECT 1 FROM jogos_clube WHERE competicao_id = :idComp AND simulador_interno = 1 AND fase = 2 AND grupo IN ('T', 'R') LIMIT 1");
		$stJaSplit->execute([':idComp' => $idCompeticao]);
		if ($stJaSplit->fetch()) {
			return ['advanced' => false, 'jogos_criados' => 0, 'error' => 'A 2ª Fase (Split) já foi gerada.'];
		}

		// 2. Carregar jogos da 1ª Fase
		$stF1 = $this->conn->prepare("SELECT * FROM jogos_clube WHERE competicao_id = :idComp AND simulador_interno = 1 AND fase = 2 AND (grupo IS NULL OR grupo = '') ORDER BY data ASC, id ASC");
		$stF1->execute([':idComp' => $idCompeticao]);
		$jogosFase1 = $stF1->fetchAll(PDO::FETCH_ASSOC);
		if (empty($jogosFase1)) {
			return ['advanced' => false, 'jogos_criados' => 0, 'error' => 'Nenhum jogo da 1ª Fase encontrado.'];
		}

		$now = time();
		foreach ($jogosFase1 as $jg) {
			if ((int)$jg['status'] !== 1) {
				return ['advanced' => false, 'jogos_criados' => 0, 'error' => 'Ainda há jogos pendentes na 1ª Fase.'];
			}
			if (!$forcarManual) {
				$dtMatch = !empty($jg['data']) ? strtotime($jg['data']) : $now;
				$temPen = ($jg['timeA_penaltis'] !== null && $jg['timeB_penaltis'] !== null);
				$durSec = $temPen ? (150 * 60) : (120 * 60);
				if ($now < ($dtMatch + $durSec)) {
					return ['advanced' => false, 'jogos_criados' => 0, 'error' => null];
				}
			}
		}

		// 3. Calcular classificação da 1ª Fase
		$regrasPtsSplit = extrairRegrasPontuacao($optComp);
		$stats = [];
		$maxRoundPhase1 = 0;
		foreach ($jogosFase1 as $j) {
			$rk = trim((string)($j['rodada_chave'] ?? ''));
			if (preg_match('/^rodada_(\d+)$/', $rk, $mRk)) {
				$rNum = intval($mRk[1]);
				if ($rNum > $maxRoundPhase1) {
					$maxRoundPhase1 = $rNum;
				}
			}

			$idA = intval($j['timeA_id'] ?? 0);
			$idB = intval($j['timeB_id'] ?? 0);
			if ($idA === 0 || $idB === 0) {
				continue;
			}
			foreach ([$idA, $idB] as $tid) {
				if (!isset($stats[$tid])) {
					$stats[$tid] = [
						'id' => $tid,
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
			$gA = intval($j['timeA_gols'] ?? 0);
			$gB = intval($j['timeB_gols'] ?? 0);
			$stats[$idA]['gp'] += $gA;
			$stats[$idA]['gc'] += $gB;
			$stats[$idB]['gp'] += $gB;
			$stats[$idB]['gc'] += $gA;
			if ($gA > $gB) {
				$stats[$idA]['pontos'] += $regrasPtsSplit['vitoria'];
				$stats[$idA]['vitorias']++;
				$stats[$idB]['derrotas']++;
			} elseif ($gB > $gA) {
				$stats[$idB]['pontos'] += $regrasPtsSplit['vitoria'];
				$stats[$idB]['vitorias']++;
				$stats[$idA]['derrotas']++;
			} else {
				$stats[$idA]['pontos'] += $regrasPtsSplit['empate'];
				$stats[$idB]['pontos'] += $regrasPtsSplit['empate'];
				$stats[$idA]['empates']++;
				$stats[$idB]['empates']++;
			}
		}

		$standings = ordenarClassificacaoPorCriterios(array_values($stats), $jogosFase1, $optComp['desempate_grupos'] ?? 'SG,GP,VI,CD', $regrasPtsSplit['vitoria'], $regrasPtsSplit['empate']);
		$totalTimes = count($standings);
		if ($totalTimes < 4) {
			return ['advanced' => false, 'jogos_criados' => 0, 'error' => 'São necessários pelo menos 4 times para realizar o Split.'];
		}
		if ($maxRoundPhase1 <= 0) {
			$maxRoundPhase1 = ($totalTimes % 2 === 0) ? ($totalTimes - 1) : $totalTimes;
		}

		$half = intdiv($totalTimes, 2);
		$topIds = [];
		$bottomIds = [];
		foreach ($standings as $idx => $row) {
			if ($idx < $half) {
				$topIds[] = intval($row['id']);
			} else {
				$bottomIds[] = intval($row['id']);
			}
		}

		// Persistir grupos do Split no config_formato
		$cfg['split_grupos'] = [
			'T' => $topIds,
			'R' => $bottomIds
		];
		$this->salvarConfigFormato($idCompeticao, $cfg);

		$turnosPosSplit = intval($cfg['turnos_pos_split'] ?? 1);
		$roundsTop = gerarGradePosSplit($topIds, $jogosFase1, $turnosPosSplit);
		$roundsBottom = gerarGradePosSplit($bottomIds, $jogosFase1, $turnosPosSplit);
		$maxNewRounds = max(count($roundsTop), count($roundsBottom));
		if ($maxNewRounds <= 0) {
			return ['advanced' => false, 'jogos_criados' => 0, 'error' => 'Não foi possível montar as rodadas do Split.'];
		}

		$recursos = $this->carregarRecursosSqliteCompeticao($idCompeticao);
		$ldb = $recursos['ldb'];
		$estadios = $recursos['estadios'];
		$arbitros = $recursos['arbitros'];
		$estadiosTimes = isset($optComp['estadios_times']) ? intval($optComp['estadios_times']) : 1;

		$intervaloVal = (isset($optComp['intervalo_rodadas']) && intval($optComp['intervalo_rodadas']) > 0) ? intval($optComp['intervalo_rodadas']) : 1;
		$intervaloUnidade = (isset($optComp['intervalo_unidade']) && strtolower(trim((string)$optComp['intervalo_unidade'])) === 'dias') ? 'dias' : 'semanas';
		$intervaloDias = ($intervaloUnidade === 'dias') ? $intervaloVal : ($intervaloVal * 7);

		$lastDate = !empty($jogosFase1[count($jogosFase1) - 1]['data']) ? $jogosFase1[count($jogosFase1) - 1]['data'] : date('Y-m-d H:i:s');
		$baseTs = strtotime($lastDate . ' +' . $intervaloDias . ' days');
		if ($baseTs < time()) {
			$baseTs = strtotime('+1 day 16:00:00');
		}

		$optSched = $optComp;
		$optSched['data_inicial'] = date('Y-m-d', $baseTs);
		$scheduler = new CompetitionMatchScheduler($optSched);

		$jogosCriados = 0;
		for ($rIdx = 0; $rIdx < $maxNewRounds; $rIdx++) {
			$roundNumber = $maxRoundPhase1 + $rIdx + 1;
			$scheduler->startRound('rodada', (string)$roundNumber);
			$rodadaChave = 'rodada_' . $roundNumber;

			$matchesToInsert = [];
			if (isset($roundsTop[$rIdx])) {
				foreach ($roundsTop[$rIdx] as $mt) {
					$mt['grupo'] = 'T';
					$matchesToInsert[] = $mt;
				}
			}
			if (isset($roundsBottom[$rIdx])) {
				foreach ($roundsBottom[$rIdx] as $mt) {
					$mt['grupo'] = 'R';
					$matchesToInsert[] = $mt;
				}
			}

			foreach ($matchesToInsert as $mt) {
				$hId = intval($mt['home']);
				$aId = intval($mt['away']);
				$dateMatch = $scheduler->getNextMatchDateTime();
				$arbId = count($arbitros) > 0 ? (int)$arbitros[array_rand($arbitros)]['ID'] : 0;

				$estId = 0;
				if ($estadiosTimes == 1 && $ldb && $hId != 0) {
					try {
						$stEstC = $ldb->prepare("SELECT Estadio FROM clube WHERE ID = ? LIMIT 1");
						$stEstC->execute([$hId]);
						$estId = (int)$stEstC->fetchColumn();
					} catch (\Throwable $e) {}
				}
				if (!$estId && !empty($estadios)) {
					$estId = (int)$estadios[array_rand($estadios)]['ID'];
				}

				$this->inserirJogo($idCompeticao, $hId, $aId, 2, $arbId, $estId, $dateMatch, "false", $mt['grupo'], null, null, null, null, $rodadaChave);
				$jogosCriados++;
			}
		}

		return ['advanced' => true, 'jogos_criados' => $jogosCriados, 'error' => null];
	}

	/**
	 * Retorna o estado atual da transição dinâmica para exibição híbrida em listajogos.php.
	 *
	 * @param int $idCompeticao
	 * @return array
	 */
	public function obterStatusAvancoDinamico($idCompeticao) {
		$res = [
			'pode_avancar' => false,
			'acao' => '',
			'label_botao' => '',
			'descricao' => '',
			'avanco_automatico' => 1,
			'aguardando_tempo_real' => false,
			'info_banner' => ''
		];

		$idCompeticao = (int)$idCompeticao;
		if ($idCompeticao <= 0) {
			return $res;
		}

		$optComp = $this->getOptions($idCompeticao);
		$tipo = isset($optComp['tipocompeticao']) ? intval($optComp['tipocompeticao']) : 0;
		if ($tipo !== 3 && $tipo !== 4) {
			return $res;
		}

		require_once dirname(__DIR__) . '/competicoes/formato_helper.php';
		$compInfo = $this->readInfo($idCompeticao);
		$cfg = normalizarConfigFormato($optComp['config_formato'] ?? null, $tipo, $compInfo['ano'] ?? null);
		$res['avanco_automatico'] = intval($cfg['avanco_automatico'] ?? 1);

		$now = time();
		$checarFase = function($sqlWhere) use ($idCompeticao, $now) {
			$stmt = $this->conn->prepare("SELECT status, data, timeA_penaltis, timeB_penaltis FROM jogos_clube WHERE competicao_id = :idComp AND simulador_interno = 1 AND {$sqlWhere}");
			$stmt->execute([':idComp' => $idCompeticao]);
			$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
			$total = count($rows);
			$simulados = 0;
			$encerradosRt = 0;
			foreach ($rows as $r) {
				if ((int)$r['status'] === 1) {
					$simulados++;
					$dt = !empty($r['data']) ? strtotime($r['data']) : $now;
					$temPen = ($r['timeA_penaltis'] !== null && $r['timeB_penaltis'] !== null);
					$dur = $temPen ? (150 * 60) : (120 * 60);
					if ($now >= ($dt + $dur)) {
						$encerradosRt++;
					}
				}
			}
			return ['total' => $total, 'simulados' => $simulados, 'encerrados_rt' => $encerradosRt];
		};

		if ($tipo === 3) {
			$st4 = $checarFase("fase = 4");
			$st5 = $checarFase("fase = 5");
			$st8 = $checarFase("fase = 8");

			if ($st4['total'] === 0) {
				$st2 = $checarFase("fase = 2");
				if ($st2['total'] > 0 && $st2['simulados'] === $st2['total']) {
					$res['pode_avancar'] = true;
					$res['acao'] = 'conferencias';
					$res['label_botao'] = 'Gerar Playoffs das Conferências';
					$res['aguardando_tempo_real'] = ($st2['encerrados_rt'] < $st2['total']);
					$res['descricao'] = 'Temporada Regular concluída! Gere as Semifinais de Conferência (jogo único, melhor seed em casa).';
				} elseif ($st2['total'] > 0) {
					$res['info_banner'] = "Temporada Regular (Conferências): {$st2['simulados']}/{$st2['total']} jogo(s) simulado(s). Os 2 campeões de divisão + 2 Wild Cards de cada conferência avançam para os Playoffs ao término.";
				}
			} elseif ($st5['total'] === 0) {
				if ($st4['simulados'] === $st4['total']) {
					$res['pode_avancar'] = true;
					$res['acao'] = 'conferencias';
					$res['label_botao'] = 'Gerar Finais de Conferência';
					$res['aguardando_tempo_real'] = ($st4['encerrados_rt'] < $st4['total']);
					$res['descricao'] = 'Semifinais de Conferência concluídas! Gere as Finais de Conferência (jogo único, melhor seed em casa).';
				}
			} elseif ($st8['total'] === 0) {
				if ($st5['simulados'] === $st5['total']) {
					$res['pode_avancar'] = true;
					$res['acao'] = 'conferencias';
					$res['label_botao'] = 'Gerar Grande Final';
					$res['aguardando_tempo_real'] = ($st5['encerrados_rt'] < $st5['total']);
					$res['descricao'] = 'Finais de Conferência concluídas! Gere a Grande Final entre os campeões das duas conferências.';
				}
			}
		} elseif ($tipo === 4) {
			$stSplit = $checarFase("fase = 2 AND grupo IN ('T', 'R')");
			if ($stSplit['total'] === 0) {
				$stF1 = $checarFase("fase = 2 AND (grupo IS NULL OR grupo = '')");
				if ($stF1['total'] > 0 && $stF1['simulados'] === $stF1['total']) {
					$res['pode_avancar'] = true;
					$res['acao'] = 'split';
					$res['label_botao'] = 'Gerar 2ª Fase (Split Título / Rebaixamento)';
					$res['aguardando_tempo_real'] = ($stF1['encerrados_rt'] < $stF1['total']);
					$res['descricao'] = '1ª Fase concluída! Divida a liga ao meio em Grupo do Título e Grupo do Rebaixamento com inversão automática de mandos.';
				} elseif ($stF1['total'] > 0) {
					$res['info_banner'] = "1ª Fase (Turno Único) em andamento: {$stF1['simulados']}/{$stF1['total']} jogo(s) simulado(s). A 2ª Fase (Split Título / Rebaixamento) será liberada ao término do turno.";
				}
			}
		}

		return $res;
	}

	public function temJogosSimulados($idCompeticao) {
		$idCompeticao = (int)$idCompeticao;
		$query = "SELECT COUNT(*) as total FROM jogos_clube WHERE competicao_id = :id AND simulador_interno = 1 AND (status = 1 OR timeA_gols IS NOT NULL)";
		$stmt = $this->conn->prepare($query);
		$stmt->bindParam(':id', $idCompeticao, PDO::PARAM_INT);
		$stmt->execute();
		$row = $stmt->fetch(PDO::FETCH_ASSOC);
		return (intval($row['total'] ?? 0) > 0);
	}

	public function excluir($idCompeticao, $userId, $isAdmin = false) {
		$idCompeticao = (int)$idCompeticao;
		$userId = (int)$userId;

		// 1. Verificar se a competição existe e se o usuário tem permissão
		$queryComp = "SELECT id, nome, ano, logo, dono FROM " . $this->table_name . " WHERE id = :id LIMIT 1";
		$stmtComp = $this->conn->prepare($queryComp);
		$stmtComp->bindParam(':id', $idCompeticao, PDO::PARAM_INT);
		$stmtComp->execute();
		$comp = $stmtComp->fetch(PDO::FETCH_ASSOC);

		if (!$comp) {
			return ['success' => false, 'error' => 'Competição não encontrada.'];
		}

		if (!$isAdmin && intval($comp['dono']) !== $userId) {
			return ['success' => false, 'error' => 'Você não tem permissão para excluir esta competição.'];
		}

		// 2. Bloquear se houver jogos simulados ou finalizados (exceto para Admin)
		if (!$isAdmin && $this->temJogosSimulados($idCompeticao)) {
			return ['success' => false, 'error' => 'Não é possível excluir esta competição pois ela já possui jogos simulados ou finalizados.'];
		}

		// 3. Executar limpeza em cascata com transação
		try {
			$this->conn->beginTransaction();

			// Obter IDs e paths dos jogos do simulador interno desta competição
			$stmtSub = $this->conn->prepare("SELECT id, path FROM jogos_clube WHERE competicao_id = :id AND simulador_interno = 1");
			$stmtSub->execute([':id' => $idCompeticao]);
			$matchRows = $stmtSub->fetchAll(PDO::FETCH_ASSOC);
			$matchIds = [];
			$deletedMatchPaths = [];
			foreach ($matchRows as $mRow) {
				$matchIds[] = (int)$mRow['id'];
				if (!empty($mRow['path'])) {
					$deletedMatchPaths[] = $mRow['path'];
				}
			}
			if (!empty($matchIds)) {
				$inQuery = implode(',', array_map('intval', $matchIds));
				$this->conn->exec("DELETE FROM jogos_clube_eventos WHERE id_jogo IN ($inQuery)");
				$this->conn->exec("DELETE FROM jogos_clube_escalacao WHERE id_partida IN ($inQuery)");
			}

			// Remover jogos agendados/não simulados do simulador interno
			$stmtDelJogos = $this->conn->prepare("DELETE FROM jogos_clube WHERE competicao_id = :id AND simulador_interno = 1");
			$stmtDelJogos->execute([':id' => $idCompeticao]);

			// Remover suspensões/cartões da competição
			try {
				$stmtDelSusp = $this->conn->prepare("DELETE FROM competicao_suspensos WHERE id_competicao = :id");
				$stmtDelSusp->execute([':id' => $idCompeticao]);
			} catch (\Throwable $e) {}

			// Remover vínculos de times
			$stmtDelTimes = $this->conn->prepare("DELETE FROM competicao_times WHERE id_competicao = :id");
			$stmtDelTimes->execute([':id' => $idCompeticao]);

			// Remover opções/regulamento
			$stmtDelOpcoes = $this->conn->prepare("DELETE FROM competicao_opcoes WHERE id_competicao = :id");
			$stmtDelOpcoes->execute([':id' => $idCompeticao]);

			// Remover log de alterações
			$stmtDelLog = $this->conn->prepare("DELETE FROM competicao_alteracoes_log WHERE id_competicao = :id");
			$stmtDelLog->execute([':id' => $idCompeticao]);

			// Remover registro principal da competição
			$stmtDelComp = $this->conn->prepare("DELETE FROM " . $this->table_name . " WHERE id = :id");
			$stmtDelComp->execute([':id' => $idCompeticao]);

			$this->conn->commit();

			// 4. Remover arquivo SQLite da competição (.db3) se existir
			$baseDir = dirname(__DIR__);
			$docRoot = (isset($_SERVER['DOCUMENT_ROOT']) && $_SERVER['DOCUMENT_ROOT'] !== '') ? $_SERVER['DOCUMENT_ROOT'] : $baseDir;
			$db3Paths = [
				$baseDir . "/competicoes/databases/" . $idCompeticao . "-database.db3",
				$docRoot . "/competicoes/databases/" . $idCompeticao . "-database.db3"
			];
			foreach ($db3Paths as $p) {
				if (file_exists($p)) {
					@unlink($p);
				}
			}

			// 5. Remover logo do disco se existir e não for imagem padrão
			$logoFile = $comp['logo'] ?? '';
			if (!empty($logoFile) && $logoFile !== '0.png' && $logoFile !== 'flag.png' && $logoFile !== 'default.webp') {
				$logoPaths = [
					$baseDir . "/images/competicoes/" . $logoFile,
					$docRoot . "/images/competicoes/" . $logoFile
				];
				foreach ($logoPaths as $lp) {
					if (file_exists($lp)) {
						@unlink($lp);
					}
				}
			}

			// 6. Remover arquivos físicos de súmulas (.hyl, .hyj, .png, .pdf)
			require_once $baseDir . '/competicoes/sumula_helper.php';
			$nomeComp = $comp['nome'] ?? '';
			$anoComp = $comp['ano'] ?? '';
			$nomeComposto = (!empty($anoComp) && !empty($nomeComp)) ? ($anoComp . " - " . $nomeComp) : $nomeComp;

			if (!empty($nomeComposto)) {
				// SEGURANÇA CONTRA HOMÔNIMAS:
				// Checar se ainda existe outra competição cadastrada com exatamente o mesmo Nome e Ano
				$stmtOutrasHomonimas = $this->conn->prepare("SELECT COUNT(*) FROM " . $this->table_name . " WHERE nome = :n AND ano = :a AND id != :id");
				$stmtOutrasHomonimas->execute([':n' => $nomeComp, ':a' => $anoComp, ':id' => $idCompeticao]);
				$qtdHomonimas = (int)$stmtOutrasHomonimas->fetchColumn();

				if ($qtdHomonimas > 0) {
					// Existe outra competição homônima ativa: JAMAIS apagar a pasta inteira!
					// Remove cirurgicamente apenas os arquivos das partidas associadas a esta competição
					if (!empty($deletedMatchPaths)) {
						foreach ($deletedMatchPaths as $pDel) {
							apagarArquivosPartidaSimulada($nomeComposto, $pDel, $docRoot);
						}
					}
				} else {
					// Não há nenhuma outra competição com esse nome e ano: pode remover a pasta com segurança
					apagarDiretorioCompeticaoPartidas($nomeComposto, $docRoot);
				}
			}

			return ['success' => true];
		} catch (\Exception $e) {
			if ($this->conn->inTransaction()) {
				$this->conn->rollBack();
			}
			return ['success' => false, 'error' => 'Falha ao excluir competição: ' . $e->getMessage()];
		}
	}

	/**
	 * Valida em lote a integridade de clubes do portal antes da importação para uma competição.
	 */
	public function validarIntegridadeTimesPortal($teams) {
		$result = [
			'valid' => [],
			'invalid' => [],
			'errorsByClubId' => []
		];

		if (empty($teams) || !is_array($teams)) {
			return $result;
		}

		$docRoot = !empty($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] : dirname(__DIR__);
		include_once($docRoot . "/objetos/time.php");
		$timeObj = new Time($this->conn);

		$ids = [];
		$idsByName = [];
		foreach ($teams as $club) {
			$clubId = intval($club['ID'] ?? 0);
			if ($clubId <= 0) {
				continue;
			}
			$ids[] = $clubId;
			$clubNameKey = trim((string)($club['Nome'] ?? ''));
			if (!isset($idsByName[$clubNameKey])) {
				$idsByName[$clubNameKey] = [];
			}
			$idsByName[$clubNameKey][] = $clubId;
		}

		if (empty($ids)) {
			return $result;
		}

		$errorsByClubId = [];
		$addErrorByName = function($clubName, $reason) use (&$idsByName, &$errorsByClubId) {
			$key = trim((string)$clubName);
			if (!isset($idsByName[$key])) {
				return;
			}
			foreach ($idsByName[$key] as $cid) {
				if (!isset($errorsByClubId[$cid])) {
					$errorsByClubId[$cid] = [];
				}
				if (!in_array($reason, $errorsByClubId[$cid], true)) {
					$errorsByClubId[$cid][] = $reason;
				}
			}
		};

		if ($elencoMenor = $timeObj->verificarElencoMenor(null, $ids)) {
			foreach ($elencoMenor as $timeErro) {
				$addErrorByName($timeErro[0] ?? '', "Possui menos de 13 jogadores no elenco");
			}
		}
		if ($elencoMaior = $timeObj->verificarElencoMaior(null, $ids)) {
			foreach ($elencoMaior as $timeErro) {
				$addErrorByName($timeErro[0] ?? '', "Possui mais de 23 jogadores no elenco");
			}
		}
		if ($capitaoTime = $timeObj->verificarCapitao(null, $ids)) {
			foreach ($capitaoTime as $timeErro) {
				$addErrorByName($timeErro[0] ?? '', "Sem capitão definido");
			}
		}
		if ($penaltisTime = $timeObj->verificarPenaltis(null, $ids)) {
			foreach ($penaltisTime as $timeErro) {
				$addErrorByName($timeErro[0] ?? '', "Sem todos os cobradores de pênaltis definidos");
			}
		}
		if ($goleirosTime = $timeObj->verificarGoleiros(null, $ids)) {
			foreach ($goleirosTime as $timeErro) {
				$addErrorByName($timeErro[0] ?? '', "Número incorreto de goleiros escalados");
			}
		}
		if ($escalacaoTime = $timeObj->verificarEscalacoes(null, $ids)) {
			foreach ($escalacaoTime as $timeErro) {
				$addErrorByName($timeErro[0] ?? '', "Não possui os 11 titulares escalados");
			}
		}
		if ($aposentadosTime = $timeObj->verificarAposentados(null, $ids)) {
			foreach ($aposentadosTime as $timeErro) {
				$addErrorByName($timeErro[0] ?? '', "Possui jogadores acima da idade limite");
			}
		}
		if ($tecnicosTimes = $timeObj->verificarTecnicos(null, $ids)) {
			foreach ($tecnicosTimes as $tecErr) {
				$qtd = intval($tecErr[1] ?? 0);
				if ($qtd === 0) {
					$msgTec = "Sem técnico definido";
				} elseif ($qtd > 1) {
					$msgTec = "Possui {$qtd} técnicos vinculados simultaneamente";
				} else {
					$msgTec = "Problema no cadastro de técnico";
				}
				$addErrorByName($tecErr[0] ?? '', $msgTec);
			}
		}
		if ($climaEstadioTimes = $timeObj->verificarClimaEstadio(null, $ids)) {
			foreach ($climaEstadioTimes as $timeErro) {
				$addErrorByName($timeErro[0] ?? '', "Sem estádio associado ou estádio sem clima cadastrado");
			}
		}

		foreach ($teams as $club) {
			$clubId = intval($club['ID'] ?? 0);
			if ($clubId <= 0) {
				continue;
			}
			if (isset($errorsByClubId[$clubId])) {
				$result['invalid'][] = [
					'club' => $club,
					'reasons' => $errorsByClubId[$clubId]
				];
			} else {
				$result['valid'][] = $club;
			}
		}

		$result['errorsByClubId'] = $errorsByClubId;
		return $result;
	}

	/**
	 * Importa os times de uma liga para o SQLite e tabela competicao_times da competição.
	 */
	public function importarTimesLiga($idCompeticao, $leagueTeams, $idPaisPadrao, $sqliteDb = null) {
		$idCompeticao = intval($idCompeticao);
		$idPaisPadrao = intval($idPaisPadrao);
		$totalTeams = is_array($leagueTeams) ? count($leagueTeams) : 0;

		if ($idCompeticao <= 0 || $totalTeams === 0) {
			return [
				'imported' => 0,
				'total' => $totalTeams,
				'skipped' => [],
				'sqlite_error' => null
			];
		}

		$validation = $this->validarIntegridadeTimesPortal($leagueTeams);
		$docRoot = !empty($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] : dirname(__DIR__);

		if ($sqliteDb === null) {
			include_once($docRoot . "/config/sqliteDatabase.php");
			$sqliteDb = new SQLiteDatabase();
			$sqliteDb->fileName = $docRoot . "/competicoes/databases/" . $idCompeticao . "-database.db3";
			$sqliteDb->getConnection();
			if ($sqliteDb->conn !== null) {
				$sqliteDb->prepareTables();
			}
		}

		include_once($docRoot . "/objetos/time.php");
		include_once($docRoot . "/objetos/jogador.php");
		include_once($docRoot . "/objetos/tecnico.php");
		include_once($docRoot . "/objetos/estadio.php");
		include_once($docRoot . "/objetos/clima.php");

		$timeObj = new Time($this->conn);
		$jogadorObj = new Jogador($this->conn);
		$tecnicoObj = new Tecnico($this->conn);
		$estadioObj = new Estadio($this->conn);
		$novoClimaObj = new Clima($this->conn);

		$escSql = function($val) {
			return str_replace("'", "''", (string)$val);
		};
		$escName = function($val) {
			return str_replace("'", "''", html_entity_decode((string)$val, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
		};

		if (!empty($validation['valid'])) {
			$megaQuery = "BEGIN TRANSACTION; ";

			foreach ($validation['valid'] as $club) {
				$timePortal = intval($club['ID']);

				// Técnico
				$stmt = $tecnicoObj->exportacao(null, $timePortal);
				while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
					$nomeTecnico = $escName($row['Nome'] ?? '');
					$nivTec = intval($row['Nivel'] ?? 5);
					if ($nivTec < 1 || $nivTec > 10) $nivTec = 5;
					$menTec = intval($row['Mentalidade'] ?? 3);
					if ($menTec < 1 || $menTec > 5) $menTec = 3;
					$estTec = intval($row['Estilo'] ?? 3);
					if ($estTec < 1 || $estTec > 5) $estTec = 3;
					$megaQuery .= "INSERT OR REPLACE INTO tecnico (ID, Nome, Idade, Nivel, Mentalidade, Estilo) VALUES ('{$row['ID']}', '{$nomeTecnico}', '{$row['Idade']}', '{$nivTec}', '{$menTec}', '{$estTec}'); ";
				}

				// Jogadores
				$stmt = $jogadorObj->exportacao(null, $timePortal);
				while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
					$sp = str_pad((string)($row['StringPosicoes'] ?? ''), 15, '0');
					$megaQuery .= "INSERT OR REPLACE INTO posicaojogador (Jogador, G, LD, LE, Z, AD, AE, V, MD, ME, MC, PD, PE, MA, Am, Aa) VALUES ('{$row['idJogador']}', '{$sp[0]}', '{$sp[1]}', '{$sp[2]}', '{$sp[3]}', '{$sp[4]}', '{$sp[5]}', '{$sp[6]}', '{$sp[7]}', '{$sp[8]}', '{$sp[9]}', '{$sp[10]}', '{$sp[11]}', '{$sp[12]}', '{$sp[13]}', '{$sp[14]}'); ";

					$nomeJogador = $escName($row['nomeJogador'] ?? '');
					$megaQuery .= "INSERT OR REPLACE INTO jogador (ID, Nome, Idade, Nivel, Potencial, CrescBase, Mentalidade, CobradorFalta) VALUES ('{$row['idJogador']}', '{$nomeJogador}', '{$row['Idade']}', '{$row['Nivel']}', '0' , '0', '{$row['Mentalidade']}', '{$row['CobradorFalta']}'); ";

					$testeNacionalidade = $escSql($row['Nacionalidade'] != null ? $row['Nacionalidade'] : '-');
					$megaQuery .= "INSERT OR REPLACE INTO nacionalidades (ID_Jogador, Nacionalidade) VALUES ('{$row['idJogador']}', '{$testeNacionalidade}'); ";

					if ($sp[0] == 1) {
						$megaQuery .= "INSERT OR REPLACE INTO atributosgoleiro (Goleiro, Reflexos, Seguranca, Saidas, JogoAereo, Lancamentos, DefesaPenaltis, Determinacao, determinacaoOriginal) VALUES ('{$row['idJogador']}', '{$row['Reflexos']}', '{$row['Seguranca']}', '{$row['Saidas']}', '{$row['JogoAereo']}', '{$row['Lancamentos']}', '{$row['DefesaPenaltis']}', '1', '1'); ";
						$somaZero = abs(($row['Nivel'] * 0.50) - ($row['somaAtributos']));
						if ($somaZero > 0.5) {
							$megaQuery .= "INSERT OR REPLACE INTO jogadorpendente (idJogador) VALUES ('{$row['idJogador']}'); ";
						}
					} else {
						$megaQuery .= "INSERT OR REPLACE INTO atributosjogador (Jogador, Marcacao, Desarme, VisaoJogo, Movimentacao, Cruzamentos, Cabeceamento, Tecnica, ControleBola, Finalizacao, FaroGol, Velocidade, Forca, Determinacao, determinacaoOriginal) VALUES ('{$row['idJogador']}', '{$row['Marcacao']}', '{$row['Desarme']}', '{$row['VisaoJogo']}', '{$row['Movimentacao']}', '{$row['Cruzamentos']}', '{$row['Cabeceamento']}', '{$row['Tecnica']}', '{$row['ControleBola']}', '{$row['Finalizacao']}', '{$row['FaroGol']}', '{$row['Velocidade']}', '{$row['Forca']}', '1', '1'); ";
						$somaZero = abs(($row['Nivel'] * 0.65) - ($row['somaAtributos']));
						if ($somaZero > 0.5) {
							$megaQuery .= "INSERT OR REPLACE INTO jogadorpendente (idJogador) VALUES ('{$row['idJogador']}'); ";
						}
					}
				}

				// Estádio
				$stmt = $estadioObj->exportacao(null, $timePortal);
				while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
					$nomeEstadio = $escName($row['Nome'] ?? '');
					$megaQuery .= "INSERT OR REPLACE INTO estadio (ID, Nome, Capacidade, Clima, Altitude, Caldeirao) VALUES ('{$row['ID']}', '{$nomeEstadio}', '{$row['Capacidade']}', '{$row['Clima']}', '{$row['Altitude']}', '{$row['Caldeirao']}'); ";
				}

				// Clima
				$stmt = $novoClimaObj->exportacao(null, $timePortal);
				while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
					$nomeClima = $escName($row['nomeClima'] ?? '');
					$megaQuery .= "INSERT OR REPLACE INTO clima (ID, Nome, TempVerao, EstiloVerao, TempOutono, EstiloOutono, TempInverno, EstiloInverno, TempPrimavera, EstiloPrimavera, Hemisferio) VALUES ('{$row['idClima']}', '{$nomeClima}', '{$row['TempVerao']}', '{$row['EstiloVerao']}', '{$row['TempOutono']}', '{$row['EstiloOutono']}', '{$row['TempInverno']}', '{$row['EstiloInverno']}', '{$row['TempPrimavera']}', '{$row['EstiloPrimavera']}', '{$row['Hemisferio']}'); ";
				}

				// Clube, Elenco e Escalação
				$stmt = $timeObj->exportacao(null, $timePortal);
				while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
					$escudoTratado = $escSql("../../images/escudos/" . $row['Escudo']);
					$uni1Tratado = $escSql("../../images/uniformes/" . $row['Uniforme1']);
					$uni2Tratado = $escSql("../../images/uniformes/" . $row['Uniforme2']);
					$nomeExportado = $escName($row['Nome'] ?? '');
					$tresLetras = $escSql($row['TresLetras'] ?? '');

					$megaQuery .= "INSERT OR REPLACE INTO clube (ID, Nome, TresLetras, Estadio, Escudo, Uni1Cor1, Uni1Cor2, Uni1Cor3, Uniforme1, Uni2Cor1, Uni2Cor2, Uni2Cor3, Uniforme2, MaxTorcedores, Fidelidade) VALUES ('{$row['ID']}', '{$nomeExportado}', '{$tresLetras}', '{$row['Estadio']}', '{$escudoTratado}', '{$row['Uni1Cor1']}', '{$row['Uni1Cor2']}', '{$row['Uni1Cor3']}', '{$uni1Tratado}', '{$row['Uni2Cor1']}', '{$row['Uni2Cor2']}', '{$row['Uni2Cor3']}', '{$uni2Tratado}', '{$row['MaxTorcedores']}', '{$row['Fidelidade']}'); ";

					$elenco = array();
					$elenco[] = $row['ID'];
					$newStmt = $timeObj->getElenco($row['ID']);
					$jogadoresElenco = array();
					while ($newRow = $newStmt->fetch(PDO::FETCH_ASSOC)) {
						$jogadoresElenco[] = $newRow['ID'];
					}
					for ($i = 0; $i < 23; $i++) {
						$elenco[] = isset($jogadoresElenco[$i]) ? $jogadoresElenco[$i] : '0';
					}
					$tecStmt = $timeObj->getTecnico($row['ID']);
					$idTecnico = '0';
					if ($tecRow = $tecStmt->fetch(PDO::FETCH_ASSOC)) {
						$idTecnico = !empty($tecRow['tecnico']) ? $tecRow['tecnico'] : '0';
					}
					$elenco[] = $idTecnico;

					$megaQuery .= "INSERT OR REPLACE INTO elenco (Clube, Jogador1, Jogador2, Jogador3, Jogador4, Jogador5, Jogador6, Jogador7, Jogador8, Jogador9, Jogador10, Jogador11, Jogador12, Jogador13, Jogador14, Jogador15, Jogador16, Jogador17, Jogador18, Jogador19, Jogador20, Jogador21, Jogador22, Jogador23, Tecnico) VALUES ('{$elenco[0]}', '{$elenco[1]}', '{$elenco[2]}', '{$elenco[3]}', '{$elenco[4]}', '{$elenco[5]}', '{$elenco[6]}', '{$elenco[7]}', '{$elenco[8]}', '{$elenco[9]}', '{$elenco[10]}', '{$elenco[11]}', '{$elenco[12]}', '{$elenco[13]}', '{$elenco[14]}', '{$elenco[15]}', '{$elenco[16]}', '{$elenco[17]}', '{$elenco[18]}', '{$elenco[19]}', '{$elenco[20]}', '{$elenco[21]}', '{$elenco[22]}', '{$elenco[23]}', '{$elenco[24]}'); ";

					$escalacao = array();
					$escalacao[] = $row['ID'];
					$escStmt = $timeObj->getEscalacao($row['ID']);
					$titulares = array();
					while ($escRow = $escStmt->fetch(PDO::FETCH_ASSOC)) {
						$titulares[] = [
							'posicao' => $escRow['posicaoBase'] ?? '',
							'jogador' => $escRow['jogador'] ?? '0'
						];
					}
					for ($i = 0; $i < 11; $i++) {
						$escalacao[] = isset($titulares[$i]['posicao']) ? $escSql($titulares[$i]['posicao']) : '';
						$escalacao[] = isset($titulares[$i]['jogador']) ? $titulares[$i]['jogador'] : '0';
					}

					$capStmt = $timeObj->getCapitao($row['ID']);
					$idCapitao = '0';
					if ($capRow = $capStmt->fetch(PDO::FETCH_ASSOC)) {
						$idCapitao = !empty($capRow['jogador']) ? $capRow['jogador'] : '0';
					}
					$escalacao[] = $idCapitao;

					$penStmt = $timeObj->getPenaltis($row['ID']);
					$batedoresPenalti = array();
					while ($penRow = $penStmt->fetch(PDO::FETCH_ASSOC)) {
						$batedoresPenalti[] = !empty($penRow['jogador']) ? $penRow['jogador'] : '0';
					}
					for ($i = 0; $i < 3; $i++) {
						$escalacao[] = isset($batedoresPenalti[$i]) ? $batedoresPenalti[$i] : '0';
					}

					$megaQuery .= "INSERT OR REPLACE INTO escalacao (Clube, Pos1, Jogador1, Pos2, Jogador2, Pos3, Jogador3, Pos4, Jogador4, Pos5, Jogador5, Pos6, Jogador6, Pos7, Jogador7, Pos8, Jogador8, Pos9, Jogador9, Pos10, Jogador10, Pos11, Jogador11, Capitao, Penalti1, Penalti2, Penalti3) VALUES ('{$escalacao[0]}', '{$escalacao[1]}', '{$escalacao[2]}', '{$escalacao[3]}', '{$escalacao[4]}', '{$escalacao[5]}', '{$escalacao[6]}', '{$escalacao[7]}', '{$escalacao[8]}', '{$escalacao[9]}', '{$escalacao[10]}', '{$escalacao[11]}', '{$escalacao[12]}', '{$escalacao[13]}', '{$escalacao[14]}', '{$escalacao[15]}', '{$escalacao[16]}', '{$escalacao[17]}', '{$escalacao[18]}', '{$escalacao[19]}', '{$escalacao[20]}', '{$escalacao[21]}', '{$escalacao[22]}', '{$escalacao[23]}', '{$escalacao[24]}', '{$escalacao[25]}', '{$escalacao[26]}'); ";
				}
			}

			$megaQuery .= "COMMIT; ";

			try {
				$sqliteDb->directRun($megaQuery);
			} catch (\Throwable $e) {
				$skippedOnError = [];
				foreach ($leagueTeams as $club) {
					$cid = intval($club['ID'] ?? 0);
					$skippedOnError[] = [
						'id' => $cid,
						'nome' => $club['Nome'] ?? '',
						'reasons' => $validation['errorsByClubId'][$cid] ?? ['Erro ao gravar dados no banco SQLite da competição.']
					];
				}
				return [
					'imported' => 0,
					'total' => $totalTeams,
					'skipped' => $skippedOnError,
					'sqlite_error' => $e->getMessage()
				];
			}
		}

		$importedCount = 0;
		$skipped = [];
		$slotIndex = 1;

		foreach ($leagueTeams as $club) {
			$clubId = intval($club['ID'] ?? 0);
			$paisTime = !empty($club['Pais']) ? intval($club['Pais']) : $idPaisPadrao;

			if ($clubId > 0 && !isset($validation['errorsByClubId'][$clubId])) {
				if ($this->alterarTimePortal($idCompeticao, $slotIndex, $paisTime, $clubId)) {
					$importedCount++;
				} else {
					$skipped[] = [
						'id' => $clubId,
						'nome' => $club['Nome'] ?? '',
						'reasons' => ['Falha ao registrar vaga na competição.']
					];
				}
			} else {
				$this->alterarPaisTime($idCompeticao, $slotIndex, $paisTime);
				$skipped[] = [
					'id' => $clubId,
					'nome' => $club['Nome'] ?? '',
					'reasons' => $validation['errorsByClubId'][$clubId] ?? ['Time inválido para importação.']
				];
			}

			$slotIndex++;
		}

		return [
			'imported' => $importedCount,
			'total' => $totalTeams,
			'skipped' => $skipped,
			'sqlite_error' => null
		];
	}

	/**
	 * Vincula ou desvincula uma competição (temporada) de uma liga.
	 */
	public function vincularLiga($idCompeticao, $idLiga, $userId, $isAdmin = false) {
		$idCompeticao = intval($idCompeticao);
		$idLiga = ($idLiga !== null && $idLiga !== '' && intval($idLiga) > 0) ? intval($idLiga) : null;
		$userId = intval($userId);

		if ($idCompeticao <= 0) {
			return ['success' => false, 'error' => 'Competição inválida.'];
		}

		$stComp = $this->conn->prepare("SELECT id, dono, id_liga FROM " . $this->table_name . " WHERE id = :id LIMIT 1");
		$stComp->execute([':id' => $idCompeticao]);
		$comp = $stComp->fetch(PDO::FETCH_ASSOC);
		if (!$comp) {
			return ['success' => false, 'error' => 'Competição não encontrada.'];
		}

		$ligaNome = null;
		if ($idLiga !== null) {
			$stLiga = $this->conn->prepare("SELECT l.id, l.nome, l.Pais as idPais, p.dono as idDonoPais FROM liga l LEFT JOIN paises p ON p.id = l.Pais WHERE l.id = :idLiga LIMIT 1");
			$stLiga->execute([':idLiga' => $idLiga]);
			$ligaRow = $stLiga->fetch(PDO::FETCH_ASSOC);
			if (!$ligaRow) {
				return ['success' => false, 'error' => 'Liga de destino não encontrada.'];
			}
			$donoComp = intval($comp['dono'] ?? 0);
			$donoLiga = intval($ligaRow['idDonoPais'] ?? 0);
			if (!$isAdmin && !($userId > 0 && $donoComp === $userId && $donoLiga === $userId)) {
				return ['success' => false, 'error' => 'Sem permissão para vincular esta competição à liga selecionada.'];
			}
			$ligaNome = (string)$ligaRow['nome'];
		} else {
			$currentLigaId = intval($comp['id_liga'] ?? 0);
			$currentLigaDono = 0;
			if ($currentLigaId > 0) {
				$stCurLiga = $this->conn->prepare("SELECT p.dono as idDonoPais FROM liga l LEFT JOIN paises p ON p.id = l.Pais WHERE l.id = :idLiga LIMIT 1");
				$stCurLiga->execute([':idLiga' => $currentLigaId]);
				$curLigaRow = $stCurLiga->fetch(PDO::FETCH_ASSOC);
				if ($curLigaRow) {
					$currentLigaDono = intval($curLigaRow['idDonoPais'] ?? 0);
				}
			}
			$donoComp = intval($comp['dono'] ?? 0);
			if (!$isAdmin && !($userId > 0 && ($donoComp === $userId || ($currentLigaDono > 0 && $currentLigaDono === $userId)))) {
				return ['success' => false, 'error' => 'Sem permissão para desvincular esta competição.'];
			}
		}

		$stUpd = $this->conn->prepare("UPDATE " . $this->table_name . " SET id_liga = :id_liga WHERE id = :id");
		if ($idLiga !== null) {
			$stUpd->bindValue(':id_liga', $idLiga, PDO::PARAM_INT);
		} else {
			$stUpd->bindValue(':id_liga', null, PDO::PARAM_NULL);
		}
		$stUpd->bindValue(':id', $idCompeticao, PDO::PARAM_INT);
		if (!$stUpd->execute()) {
			return ['success' => false, 'error' => 'Erro ao atualizar vínculo no banco de dados.'];
		}

		return [
			'success' => true,
			'id_liga' => $idLiga,
			'liga_nome' => $ligaNome
		];
	}

	/**
	 * Lista todas as temporadas simuladas (e visões acumuladas) vinculadas a uma liga.
	 */
	public function listarTemporadasPorLiga($idLiga) {
		$idLiga = intval($idLiga);
		if ($idLiga <= 0) {
			return ['temporadas' => [], 'agrupadas' => []];
		}

		$query = "
			SELECT
				a.id, a.nome, a.ano, a.logo, a.trofeu, a.genero, a.tipo, a.dono,
				o.numero_times, o.tipocompeticao, o.turnos_pontos_corridos,
				(CASE
					WHEN o.id_competicao IS NULL
					  OR CONCAT(o.numero_times, o.limite_fichas, o.subir_live, o.sorteio, o.golfora, o.finalunica, o.tipocompeticao, o.criteriodesempate, o.criteriodesempatefinal, o.suspensao, o.zeraramarelos, o.alteracoeselenco, o.jogadoresadicionais) IS NULL
					THEN 1 ELSE 0
				END) AS options_missing,
				(SELECT COUNT(DISTINCT ct.codigo_time) FROM competicao_times ct WHERE ct.id_competicao = a.id AND ct.has_team = '1') AS times_inseridos,
				COALESCE(js.total_jogos, 0) AS total_jogos,
				COALESCE(js.jogos_simulados, 0) AS jogos_simulados,
				COALESCE(js.jogos_pendentes, 0) AS jogos_pendentes,
				COALESCE(js.has_knockout, 0) AS has_knockout,
				COALESCE(js.final_simulada, 0) AS final_simulada,
				COALESCE(js.has_split_phase2, 0) AS has_split_phase2
			FROM " . $this->table_name . " a
			LEFT JOIN competicao_opcoes o ON o.id_competicao = a.id
			LEFT JOIN (
				SELECT
					competicao_id,
					COUNT(*) AS total_jogos,
					SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) AS jogos_simulados,
					SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END) AS jogos_pendentes,
					MAX(CASE WHEN fase > 2 THEN 1 ELSE 0 END) AS has_knockout,
					SUM(CASE WHEN fase = 8 AND status = 1 THEN 1 ELSE 0 END) AS final_simulada,
					MAX(CASE WHEN fase = 2 AND grupo IN ('T', 'R') THEN 1 ELSE 0 END) AS has_split_phase2
				FROM jogos_clube
				WHERE simulador_interno = 1
				GROUP BY competicao_id
			) js ON js.competicao_id = a.id
			WHERE a.id_liga = :idLiga
			ORDER BY a.ano DESC, a.id DESC
		";

		$stmt = $this->conn->prepare($query);
		$stmt->bindValue(':idLiga', $idLiga, PDO::PARAM_INT);
		$stmt->execute();
		$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

		$formatoLabels = [
			0 => 'Misto',
			1 => 'Mata-mata',
			2 => 'Pontos Corridos',
			3 => 'Conferências + Playoffs',
			4 => 'Pontos Corridos + Split'
		];

		$temporadas = [];
		foreach ($rows as $r) {
			$totalTimes = intval($r['numero_times'] ?? 0);
			$timesInseridos = intval($r['times_inseridos'] ?? 0);
			$totalJogos = intval($r['total_jogos'] ?? 0);
			$jogosSimulados = intval($r['jogos_simulados'] ?? 0);
			$jogosPendentes = intval($r['jogos_pendentes'] ?? 0);
			$hasKnockout = intval($r['has_knockout'] ?? 0) > 0;
			$finalSimulada = intval($r['final_simulada'] ?? 0);
			$hasSplitPhase2 = intval($r['has_split_phase2'] ?? 0) > 0;
			$tipoFormato = isset($r['tipocompeticao']) ? intval($r['tipocompeticao']) : 0;
			$optionsMissing = intval($r['options_missing'] ?? 0) === 1;

			if ($timesInseridos === 0 && $totalJogos > 0) {
				$timesInseridos = max($timesInseridos, $totalTimes);
			}

			$isFinalizada = false;
			if ($hasKnockout || $tipoFormato === 3) {
				$isFinalizada = ($finalSimulada > 0);
			} elseif ($tipoFormato === 4) {
				$isFinalizada = ($hasSplitPhase2 && $totalJogos > 0 && $jogosPendentes === 0 && $jogosSimulados > 0);
			} else {
				$isFinalizada = ($totalJogos > 0 && $jogosPendentes === 0 && $jogosSimulados > 0);
			}

			if ($optionsMissing) {
				$statusCodigo = 0;
				$statusLabel = 'Em criação';
				$statusClass = 'status-em-criacao';
			} elseif ($timesInseridos < $totalTimes) {
				$statusCodigo = 1;
				$statusLabel = 'Aguardando times';
				$statusClass = 'status-aguardando-times';
			} elseif ($isFinalizada) {
				$statusCodigo = 4;
				$statusLabel = 'Finalizada';
				$statusClass = 'status-finalizada';
			} elseif ($jogosSimulados > 0) {
				$statusCodigo = 3;
				$statusLabel = 'Em andamento';
				$statusClass = 'status-em-andamento';
			} else {
				$statusCodigo = 2;
				$statusLabel = 'Pronta para simular';
				$statusClass = 'status-pronta-simular';
			}

			$progressoJogos = ($totalJogos > 0) ? min(100, (int)round(($jogosSimulados / $totalJogos) * 100)) : 0;

			$temporadas[] = [
				'id' => intval($r['id']),
				'nome' => (string)$r['nome'],
				'ano' => (string)($r['ano'] ?? ''),
				'logo' => !empty($r['logo']) ? (string)$r['logo'] : '0.png',
				'trofeu' => !empty($r['trofeu']) ? (string)$r['trofeu'] : null,
				'genero' => intval($r['genero'] ?? 0),
				'tipo' => intval($r['tipo'] ?? 0),
				'dono' => intval($r['dono'] ?? 0),
				'numero_times' => $totalTimes,
				'times_inseridos' => $timesInseridos,
				'formato_codigo' => $tipoFormato,
				'formato_label' => $formatoLabels[$tipoFormato] ?? 'Competição',
				'total_jogos' => $totalJogos,
				'jogos_simulados' => $jogosSimulados,
				'jogos_pendentes' => $jogosPendentes,
				'progresso_jogos' => $progressoJogos,
				'status_codigo' => $statusCodigo,
				'status_label' => $statusLabel,
				'status_class' => $statusClass
			];
		}

		$agrupadas = [];
		try {
			$stAgr = $this->conn->prepare("
				SELECT
					ca.id, ca.nome, ca.id_competicao_1, ca.id_competicao_2, ca.dono,
					c1.nome AS comp1_nome, c1.ano AS comp1_ano,
					c2.nome AS comp2_nome, c2.ano AS comp2_ano
				FROM competicoes_agrupadas ca
				INNER JOIN " . $this->table_name . " c1 ON c1.id = ca.id_competicao_1
				INNER JOIN " . $this->table_name . " c2 ON c2.id = ca.id_competicao_2
				WHERE c1.id_liga = :idLiga1 OR c2.id_liga = :idLiga2
				ORDER BY ca.id DESC
			");
			$stAgr->execute([':idLiga1' => $idLiga, ':idLiga2' => $idLiga]);
			$agrupadas = $stAgr->fetchAll(PDO::FETCH_ASSOC);
		} catch (\Throwable $e) {
			$agrupadas = [];
		}

		return [
			'temporadas' => $temporadas,
			'agrupadas' => $agrupadas
		];
	}

	/**
	 * Lista competições ainda não vinculadas a nenhuma liga, priorizando sugestões com times da liga.
	 */
	public function listarCompeticoesCandidatasParaLiga($idLiga, $idPais, $nomeLiga, $userId, $isAdmin = false) {
		$idLiga = intval($idLiga);
		$idPais = intval($idPais);
		$userId = intval($userId);

		$whereOwner = $isAdmin ? "" : " AND a.dono = :userId";
		$query = "
			SELECT
				a.id, a.nome, a.ano, a.logo, a.sede, a.tipo, a.dono,
				p.sigla AS siglaSede, p.bandeira AS bandeiraSede,
				COALESCE(js.total_jogos, 0) AS total_jogos,
				COALESCE(js.jogos_simulados, 0) AS jogos_simulados,
				(
					SELECT COUNT(DISTINCT c.ID)
					FROM clube c
					WHERE c.liga = :idLigaOverlap
					  AND (
						EXISTS (SELECT 1 FROM competicao_times ct WHERE ct.id_competicao = a.id AND ct.id_time_portal = c.ID)
						OR EXISTS (SELECT 1 FROM jogos_clube jc WHERE jc.competicao_id = a.id AND jc.simulador_interno = 1 AND (jc.timeA_id = c.ID OR jc.timeB_id = c.ID))
					  )
				) AS overlap_clubes
			FROM " . $this->table_name . " a
			LEFT JOIN paises p ON p.id = a.sede
			LEFT JOIN (
				SELECT
					competicao_id,
					COUNT(*) AS total_jogos,
					SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) AS jogos_simulados
				FROM jogos_clube
				WHERE simulador_interno = 1
				GROUP BY competicao_id
			) js ON js.competicao_id = a.id
			WHERE (a.id_liga IS NULL OR a.id_liga = 0)" . $whereOwner . "
			ORDER BY a.ano DESC, a.id DESC
		";

		$stmt = $this->conn->prepare($query);
		$stmt->bindValue(':idLigaOverlap', $idLiga, PDO::PARAM_INT);
		if (!$isAdmin) {
			$stmt->bindValue(':userId', $userId, PDO::PARAM_INT);
		}
		$stmt->execute();
		$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

		$normName = function_exists('mb_strtolower')
			? mb_strtolower(trim((string)$nomeLiga), 'UTF-8')
			: strtolower(trim((string)$nomeLiga));

		$candidatas = [];
		foreach ($rows as $r) {
			$compName = function_exists('mb_strtolower')
				? mb_strtolower(trim((string)$r['nome']), 'UTF-8')
				: strtolower(trim((string)$r['nome']));
			$overlap = intval($r['overlap_clubes'] ?? 0);
			$sameCountry = ($idPais > 0 && intval($r['sede'] ?? 0) === $idPais);
			$sameName = ($normName !== '' && $compName === $normName);
			$sugerida = ($overlap > 0 || $sameName || ($sameCountry && intval($r['tipo'] ?? 0) === 1));

			$candidatas[] = [
				'id' => intval($r['id']),
				'nome' => (string)$r['nome'],
				'ano' => (string)($r['ano'] ?? ''),
				'logo' => !empty($r['logo']) ? (string)$r['logo'] : '0.png',
				'siglaSede' => (string)($r['siglaSede'] ?? ''),
				'bandeiraSede' => (string)($r['bandeiraSede'] ?? ''),
				'tipo' => intval($r['tipo'] ?? 0),
				'total_jogos' => intval($r['total_jogos'] ?? 0),
				'jogos_simulados' => intval($r['jogos_simulados'] ?? 0),
				'overlap_clubes' => $overlap,
				'same_country' => $sameCountry,
				'same_name' => $sameName,
				'sugerida' => $sugerida
			];
		}

		usort($candidatas, function($a, $b) {
			if ($a['sugerida'] !== $b['sugerida']) {
				return $a['sugerida'] ? -1 : 1;
			}
			if ($a['overlap_clubes'] !== $b['overlap_clubes']) {
				return $b['overlap_clubes'] - $a['overlap_clubes'];
			}
			if ($a['same_name'] !== $b['same_name']) {
				return $a['same_name'] ? -1 : 1;
			}
			if ($a['same_country'] !== $b['same_country']) {
				return $a['same_country'] ? -1 : 1;
			}
			$anoCmp = strcmp((string)$b['ano'], (string)$a['ano']);
			if ($anoCmp !== 0) {
				return $anoCmp;
			}
			return $b['id'] - $a['id'];
		});

		return array_slice($candidatas, 0, 150);
	}

	/**
	 * Retorna o total de temporadas vinculadas para um conjunto de IDs de liga.
	 */
	public function contarTemporadasPorLigas($ligaIds) {
		if (!is_array($ligaIds) || empty($ligaIds)) {
			return [];
		}
		$cleanIds = array_values(array_unique(array_filter(array_map('intval', $ligaIds), function($v) {
			return $v > 0;
		})));
		if (empty($cleanIds)) {
			return [];
		}

		$placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
		$stmt = $this->conn->prepare("SELECT id_liga, COUNT(*) AS total FROM " . $this->table_name . " WHERE id_liga IN (" . $placeholders . ") GROUP BY id_liga");
		$stmt->execute($cleanIds);

		$map = [];
		while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
			$map[intval($row['id_liga'])] = intval($row['total']);
		}
		return $map;
	}
}
?>
