<?php
class Estadio{

    // conexão de banco de dados e nome da tabela
    private $conn;
    private $table_name = "estadio";

    // object properties
    public $id;
    public $nome;
    public $capacidade;
    public $clima;
    public $altitude;
    public $caldeirao;
    public $pais;
    public $foto;
    public $externalID;
    public $ultimo_erro = '';

    public function __construct($db){
        $this->conn = $db;
        $this->ensureExternalIDColumn();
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

    function create(){

        //escrever query
        $query = "INSERT INTO
                    " . $this->table_name . "
                SET
                    Nome=:nome, Capacidade=:capacidade, Clima=:clima, Altitude=:altitude, Caldeirao=:caldeirao, Pais=:pais, foto=:foto, externalID=:externalID";

        $stmt = $this->conn->prepare($query);

        // posted values
        $this->nome = trim(html_entity_decode(strip_tags((string)($this->nome ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $this->capacidade = htmlspecialchars(strip_tags((string)($this->capacidade ?? '')));
        $this->clima = htmlspecialchars(strip_tags((string)($this->clima ?? '')));
        $this->altitude = htmlspecialchars(strip_tags((string)($this->altitude ?? '')));
        $this->caldeirao = htmlspecialchars(strip_tags((string)($this->caldeirao ?? '')));
        $this->pais = htmlspecialchars(strip_tags((string)($this->pais ?? '')));
        $this->foto = ($this->foto !== null && $this->foto !== '') ? htmlspecialchars(strip_tags((string)$this->foto)) : null;
        $this->externalID = ($this->externalID !== null && $this->externalID !== '') ? (int)$this->externalID : null;
        
        $altVal = strtolower(trim((string)$this->altitude));
        if ($altVal === '1' || $altVal === 'true' || $this->altitude === 1 || $this->altitude === true) {
            $this->altitude = 1;
        } else {
            $this->altitude = 0;
        }
        
        $caldVal = strtolower(trim((string)$this->caldeirao));
        if ($caldVal === '1' || $caldVal === 'true' || $this->caldeirao === 1 || $this->caldeirao === true) {
            $this->caldeirao = 1;
        } else {
            $this->caldeirao = 0;
        }


        // bind values
        $stmt->bindParam(":nome", $this->nome);
        $stmt->bindParam(":capacidade", $this->capacidade);
        $stmt->bindParam(":clima", $this->clima);
        $stmt->bindParam(":altitude", $this->altitude);
        $stmt->bindParam(":caldeirao", $this->caldeirao);
        $stmt->bindParam(":pais", $this->pais);
        $stmt->bindParam(":foto", $this->foto);
        $stmt->bindParam(":externalID", $this->externalID);

        if($stmt->execute()){
            return true;
        } else {
            return false;
        }

    }

    //ler todos os jogadores para o quadro
    function readAll($from_record_num, $records_per_page, $dono){

        $dono = htmlspecialchars(strip_tags($dono));

    $query = "SELECT
                a.ID, a.Nome, a.Capacidade, a.Clima, c.Nome as nomeClima, a.Caldeirao, a.Altitude, p.sigla as siglaPais, p.bandeira as bandeiraPais, p.id as idPais, p.dono as idDonoPais, a.foto 
            FROM
                " . $this->table_name . " a
            LEFT JOIN paises p ON a.Pais = p.id
            LEFT JOIN clima c ON a.Clima = c.ID
            WHERE p.dono = ?
            ORDER BY
                a.Capacidade DESC

            LIMIT
                {$from_record_num}, {$records_per_page}";

    $stmt = $this->conn->prepare( $query );
    $stmt->bindParam(1, $dono);
    $stmt->execute();

    return $stmt;
    }

    // used for paging products
    public function countAll($dono){

    $dono = htmlspecialchars(strip_tags($dono));



        $query =    "SELECT a.id
                    FROM " . $this->table_name . " a
                     LEFT JOIN paises p ON a.pais = p.id
                      WHERE p.dono =".$dono;


    $stmt = $this->conn->prepare( $query );
    $stmt->execute();

    $num = $stmt->rowCount();

    return $num;
    }

    function verificarDono($idEstadio){
        $idEstadio = (int)$idEstadio;
        $query = "SELECT p.dono FROM " . $this->table_name . " e INNER JOIN paises p ON e.Pais = p.id WHERE e.ID = ? LIMIT 1";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$idEstadio]);
        return (int)$stmt->fetchColumn();
    }

    function possivelApagar($idEstadio){
        require_once dirname(__DIR__) . '/lib/exclusao_audit.php';

        $idEstadio = (int)$idEstadio;
        if($idEstadio <= 0){
            return ['pode' => false, 'motivo' => 'ID de estádio inválido.'];
        }

        try {
            $stmtEst = $this->conn->prepare("SELECT ID, Nome FROM " . $this->table_name . " WHERE ID = ? LIMIT 1");
            $stmtEst->execute([$idEstadio]);
            $estRow = $stmtEst->fetch(PDO::FETCH_ASSOC);
            if(!$estRow){
                return ['pode' => false, 'motivo' => 'Estádio não encontrado.'];
            }
            $nomeEstadio = trim((string)($estRow['Nome'] ?? ''));

            // 1. Verificar clubes associados
            $stmtClube = $this->conn->prepare("SELECT COUNT(*) FROM clube WHERE Estadio = ?");
            $stmtClube->execute([$idEstadio]);
            if((int)$stmtClube->fetchColumn() > 0){
                return ['pode' => false, 'motivo' => 'O estádio está associado a um ou mais clubes.'];
            }

            // 2. Verificar histórico de identidade de clubes
            if(tabelaExisteNoBanco($this->conn, 'clube_historico')){
                $stmtHist = $this->conn->prepare("SELECT COUNT(*) FROM clube_historico WHERE estadio_id = ?");
                $stmtHist->execute([$idEstadio]);
                if((int)$stmtHist->fetchColumn() > 0){
                    return ['pode' => false, 'motivo' => 'O estádio consta no histórico de identidade de um ou mais clubes.'];
                }
            }

            // 3. Verificar partidas de competições de clubes
            if(tabelaExisteNoBanco($this->conn, 'jogos_clube')){
                $stmtJc = $this->conn->prepare("SELECT COUNT(*) FROM jogos_clube WHERE estadio_id = ?");
                $stmtJc->execute([$idEstadio]);
                if((int)$stmtJc->fetchColumn() > 0){
                    return ['pode' => false, 'motivo' => 'O estádio possui partidas cadastradas em competições de clubes.'];
                }
            }

            // 4. Verificar partidas de seleções
            if(tabelaExisteNoBanco($this->conn, 'jogos')){
                if($nomeEstadio !== ''){
                    $stmtJog = $this->conn->prepare("SELECT COUNT(*) FROM jogos WHERE estadio = ? OR estadio = ?");
                    $stmtJog->execute([(string)$idEstadio, $nomeEstadio]);
                } else {
                    $stmtJog = $this->conn->prepare("SELECT COUNT(*) FROM jogos WHERE estadio = ?");
                    $stmtJog->execute([(string)$idEstadio]);
                }
                if((int)$stmtJog->fetchColumn() > 0){
                    return ['pode' => false, 'motivo' => 'O estádio possui partidas de seleções registradas.'];
                }
            }

            return ['pode' => true, 'motivo' => ''];
        } catch (Exception $e) {
            error_log("Erro ao verificar travas do estadio {$idEstadio}: " . $e->getMessage());
            return ['pode' => false, 'motivo' => 'Não foi possível validar as dependências do estádio com segurança.'];
        }
    }

    //apagar estádio com log de auditoria
    function apagar($idApagar, $userId = 0, $username = ''){
        require_once dirname(__DIR__) . '/lib/exclusao_audit.php';

        $this->ultimo_erro = '';
        $idApagar = (int)$idApagar;
        if($idApagar <= 0){
            $this->ultimo_erro = 'ID de estádio inválido.';
            return false;
        }

        ensureLogExclusoesTable($this->conn);

        try {
            $stmtSnap = $this->conn->prepare("SELECT * FROM " . $this->table_name . " WHERE ID = ? LIMIT 1");
            $stmtSnap->execute([$idApagar]);
            $rowSnap = $stmtSnap->fetch(PDO::FETCH_ASSOC);

            if($rowSnap){
                registrarExclusaoAudit($this->conn, 'estadio', $idApagar, $rowSnap['Nome'] ?? '', $rowSnap, $userId, $username);
            }

            $query = "DELETE FROM " . $this->table_name . " WHERE ID = ?";
            $stmt = $this->conn->prepare($query);
            return $stmt->execute([$idApagar]);
        } catch (\Throwable $e) {
            $this->ultimo_erro = formatarErroExclusaoSql($e);
            error_log("Erro ao apagar estadio {$idApagar}: " . $e->getMessage());
            return false;
        }
    }

    //alterar estádio
    function alterar($idEstadio,$nomeEstadio,$capacidade,$pais,$altitude, $caldeirao, $clima, $foto = null, $externalID = null){

        $idEstadio = htmlspecialchars(strip_tags((string)($idEstadio ?? '')));
        $nomeEstadio = trim(html_entity_decode(strip_tags((string)($nomeEstadio ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $capacidade = htmlspecialchars(strip_tags((string)($capacidade ?? '')));
        $pais = htmlspecialchars(strip_tags((string)($pais ?? '')));
        $altitude = htmlspecialchars(strip_tags((string)($altitude ?? '')));
		$caldeirao = htmlspecialchars(strip_tags((string)($caldeirao ?? '')));
		$clima = htmlspecialchars(strip_tags((string)($clima ?? '')));
		$foto = ($foto !== null && $foto !== '') ? htmlspecialchars(strip_tags((string)$foto)) : null;
		
		$altitude = ($altitude == 'true' || $altitude == '1' || $altitude === 1) ? 1 : 0;
		$caldeirao = ($caldeirao == 'true' || $caldeirao == '1' || $caldeirao === 1) ? 1 : 0;
		
		$query_foto = ($foto != "" && $foto != null) ? ", foto=:foto" : "";
		$query_ext = ($externalID !== null) ? ", externalID=:externalID" : "";

        $query = "UPDATE " . $this->table_name . " SET Nome=:nome, Capacidade=:capacidade, Clima=:clima, Altitude=:altitude, Caldeirao=:caldeirao, Pais=:pais ".$query_foto.$query_ext." WHERE ID=:id";
        $stmt = $this->conn->prepare( $query );

        $stmt->bindParam(":nome", $nomeEstadio);
        $stmt->bindParam(":capacidade", $capacidade);
		$stmt->bindParam(":clima", $clima);
		$stmt->bindParam(":altitude", $altitude);
		$stmt->bindParam(":caldeirao", $caldeirao);
        $stmt->bindParam(":pais", $pais);
        $stmt->bindParam(":id", $idEstadio);
		if($foto != "" && $foto != null){
			$stmt->bindParam(":foto", $foto);
		} 
		if($externalID !== null){
			$extVal = ($externalID !== '' && $externalID !== null) ? (int)$externalID : null;
			$stmt->bindValue(":externalID", $extVal, $extVal !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
		}

        if($stmt->execute()){
            return true;
        } else {
            return false;
        }

    }

    function exportacao($idPais = null, $idTime = null){

        $idPais = $idPais !== null ? htmlspecialchars(strip_tags((string)$idPais)) : null;
        $idTime = $idTime !== null ? htmlspecialchars(strip_tags((string)$idTime)) : null;

        if($idPais != null){
          $query = "SELECT e.ID, e.Nome, e.Capacidade, e.Clima, e.Altitude, e.Caldeirao, e.externalID FROM estadio e WHERE e.Pais=:pais";
        } else {
          $query = "SELECT DISTINCT e.ID, e.Nome, e.Capacidade, e.Clima, e.Altitude, e.Caldeirao, e.externalID FROM clube b LEFT JOIN estadio e ON e.ID = b.Estadio WHERE b.ID=:clube";
        }
        $stmt = $this->conn->prepare( $query );
        if($idPais != null){
          $stmt->bindParam(":pais", $idPais);
        } else {
          $stmt->bindParam(":clube", $idTime);
        }
        $stmt->execute();

        return $stmt;

    }

        //verificar se já existe
        function verificar(){
            $nomeLimpo = trim(html_entity_decode(strip_tags((string)($this->nome ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $nomeHtml = htmlspecialchars($nomeLimpo, ENT_QUOTES, 'UTF-8');

            $query = "SELECT count(ID) as total FROM estadio WHERE (Nome = ? OR Nome = ?) AND Pais = ?";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(1, $nomeLimpo);
            $stmt->bindParam(2, $nomeHtml);
            $stmt->bindParam(3, $this->pais);
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $total = $row['total'] ?? 0;

            return $total;
        }

        function codigoPorNomeEPais(){
            $nomeLimpo = trim(html_entity_decode(strip_tags((string)($this->nome ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $nomeHtml = htmlspecialchars($nomeLimpo, ENT_QUOTES, 'UTF-8');

            $query = "SELECT ID FROM estadio WHERE (Nome = ? OR Nome = ?) AND Pais = ? LIMIT 0,1";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(1, $nomeLimpo);
            $stmt->bindParam(2, $nomeHtml);
            $stmt->bindParam(3, $this->pais);
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $ID = $row['ID'] ?? null;

            return $ID;
        }

        // used by select drop-down list
     function read($dono){
        $isZeroOwner = ($dono !== null && $dono !== '' && (int)$dono === 0);
        $whereClause = $isZeroOwner ? "WHERE (p.dono = 0 OR p.dono IS NULL)" : "WHERE p.dono = ?";

        //select all data
        $query = "SELECT
                    a.id, a.nome, a.capacidade, a.Pais
                FROM
                    " . $this->table_name . " a
                LEFT JOIN
                    paises p ON a.Pais = p.id
                " . $whereClause . "
                ORDER BY
                    nome";

        $stmt = $this->conn->prepare( $query );
        if (!$isZeroOwner) {
            $stmt->bindParam(1, $dono);
        }

        $stmt->execute();

        return $stmt;
    }

    public function coletarEstadioTime($idTime){
      $idTime = htmlspecialchars(strip_tags($idTime));

      $query = "SELECT a.id, a.Nome, a.Capacidade, a.Clima, a.Caldeirao, a.Altitude FROM " . $this->table_name . " a LEFT JOIN clube c ON c.Estadio = a.ID WHERE c.ID = ?";
      $stmt = $this->conn->prepare( $query );
      $stmt->bindParam(1, $idTime);
      $stmt->execute();

      return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
	
	
	    function createSqlite(){

        //escrever query
        $query = "INSERT INTO
                    estadio(ID, Nome, Capacidade, Clima, Altitude, Caldeirao)
                VALUES 
                    (:id,:nome,:capacidade,:clima,:altitude,:caldeirao) 
				ON CONFLICT DO NOTHING";

        $stmt = $this->conn->prepare($query);

        // posted values
		$this->id=htmlspecialchars(strip_tags($this->id));
        $this->nome=trim(html_entity_decode(strip_tags((string)($this->nome ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $this->capacidade=htmlspecialchars(strip_tags($this->capacidade));
        $this->clima=htmlspecialchars(strip_tags($this->clima));
        $this->altitude=htmlspecialchars(strip_tags($this->altitude));
        $this->caldeirao=htmlspecialchars(strip_tags($this->caldeirao));
        
        if($this->altitude == "false"){
            $this->altitude = 0;
        } else if ($this->altitude == "true"){
            $this->altitude = 1;
        }
        
        if($this->caldeirao == "false"){
            $this->caldeirao = 0;
        } else if ($this->caldeirao == "true"){
            $this->caldeirao = 1;
        }


        // bind values
		$stmt->bindParam(":id", $this->id);
        $stmt->bindParam(":nome", $this->nome);
        $stmt->bindParam(":capacidade", $this->capacidade);
        $stmt->bindParam(":clima", $this->clima);
        $stmt->bindParam(":altitude", $this->altitude);
        $stmt->bindParam(":caldeirao", $this->caldeirao);

        if($stmt->execute()){
            return true;
        } else {
            return false;
        }

    }
	
	function carregarListaEstadiosSqlite(){
	
		
		$query = "SELECT ID, Nome FROM estadio";
        $stmt = $this->conn->prepare( $query );

        $stmt->execute();
		return $stmt;
		
	}

    function readAllAjax($item_pesquisado, $dono = null){
        $item_pesquisado_limpo = trim(html_entity_decode(strip_tags((string)$item_pesquisado), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $item_pesquisado_html = htmlspecialchars($item_pesquisado_limpo, ENT_QUOTES, 'UTF-8');
        $dono = ($dono !== null && $dono !== '') ? (int)$dono : null;

        if($dono === null){
            $sub_query_fim = " WHERE (a.Nome LIKE ? OR a.Nome LIKE ?) ORDER BY a.Capacidade DESC, a.Nome ASC LIMIT 150";
        } else if($dono === 0){
            $sub_query_fim = " WHERE (p.dono = 0 OR p.dono IS NULL) AND (a.Nome LIKE ? OR a.Nome LIKE ?) ORDER BY a.Capacidade DESC, a.Nome ASC LIMIT 150";
        } else {
            $sub_query_fim = " WHERE p.dono = ? AND (a.Nome LIKE ? OR a.Nome LIKE ?) ORDER BY a.Capacidade DESC, a.Nome ASC LIMIT 150";
        } 

        $query = "SELECT
                    a.ID, a.Nome, a.Capacidade, a.Clima, c.Nome as nomeClima, a.Caldeirao, a.Altitude, p.sigla as siglaPais, p.bandeira as bandeiraPais, p.id as idPais, p.dono as idDonoPais, a.foto 
                FROM
                    " . $this->table_name . " a
                LEFT JOIN paises p ON a.Pais = p.id
                LEFT JOIN clima c ON a.Clima = c.ID
                " . $sub_query_fim;

        $stmt = $this->conn->prepare( $query );
        $param1 = "%" . $item_pesquisado_limpo . "%";
        $param2 = "%" . $item_pesquisado_html . "%";
            
        if($dono === null || $dono === 0){
            $stmt->bindParam(1, $param1);
            $stmt->bindParam(2, $param2);
        } else {
            $stmt->bindParam(1, $dono);
            $stmt->bindParam(2, $param1);
            $stmt->bindParam(3, $param2);
        } 

        $stmt->execute();
        return $stmt;
    }

}
?>
