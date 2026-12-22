<?php
class TrioArbitragem{

    // conexão de banco de dados e nome da tabela
    private $conn;
    private $table_name = "arbitros";

    // object properties
    public $id;
    public $nomeArbitro;
    public $nomeAuxiliarUm;
    public $nomeAuxiliarDois;
    public $estilo;
    public $pais;
	public $nivel;
	public $nascimento;
    public $nome;
    public $sigla;
    public $usuario;
    public $pontos;
    public $posicao;

    public function __construct($db){
        $this->conn = $db;
    }

    // criar trio de arbitragem
    function create(){

        //escrever query
        $query = "INSERT INTO
                    " . $this->table_name . "
                SET
                    nomeArbitro=:nomeArbitro, nomeAuxiliarUm=:nomeAuxiliarUm, nomeAuxiliarDois=:nomeAuxiliarDois, estilo=:estilo, pais=:pais, nivel=:nivel, nascimento=:nascimento ";

        $stmt = $this->conn->prepare($query);

        // posted values
        $this->nomeArbitro = htmlspecialchars(strip_tags((string)($this->nomeArbitro ?? '')));
        $this->nomeAuxiliarUm = htmlspecialchars(strip_tags((string)($this->nomeAuxiliarUm ?? '')));
        $this->nomeAuxiliarDois = htmlspecialchars(strip_tags((string)($this->nomeAuxiliarDois ?? '')));
        $this->estilo = htmlspecialchars(strip_tags((string)($this->estilo ?? '')));
        $this->pais = htmlspecialchars(strip_tags((string)($this->pais ?? '')));
        $this->nivel = htmlspecialchars(strip_tags((string)($this->nivel ?? '')));
        $this->nascimento = htmlspecialchars(strip_tags((string)($this->nascimento ?? '')));
        $this->nome = $this->nomeArbitro;
        $this->sigla = $this->nomeAuxiliarUm;
        $this->usuario = $this->nomeAuxiliarDois;
        $this->pontos = $this->estilo;
        $this->posicao = $this->pais;

         //verificar se árbitro já existe
         $tag_comparacao = (string)$this->nomeArbitro;

         $query_comparacao = "SELECT nomeArbitro FROM ". $this->table_name . " WHERE nomeArbitro = ?";
         $stmt_comparacao = $this->conn->prepare($query_comparacao);
         //$stmt_comparacao->bindParam(1, $this->nomeArbitro);
         $stmt_comparacao->bindParam(1, $this->nomeArbitro);
         $stmt_comparacao->execute();
         $result_comp = $stmt_comparacao->fetch(PDO::FETCH_ASSOC);
		 if(!isset($result_comp['nomeArbitro'])){
			 $tag_atual = "";
		 } else {
			 $tag_atual = (string)$result_comp['nomeArbitro'];
		 }
         

        // bind values
        $stmt->bindParam(":nomeArbitro", $this->nomeArbitro);
        $stmt->bindParam(":nomeAuxiliarUm", $this->nomeAuxiliarUm);
        $stmt->bindParam(":nomeAuxiliarDois", $this->nomeAuxiliarDois);
        $stmt->bindParam(":estilo", $this->estilo);
        $stmt->bindParam(":pais", $this->pais);
		$stmt->bindParam(":nivel", $this->nivel);
		$stmt->bindParam(":nascimento", $this->nascimento);


        if(trim($tag_atual) != trim($tag_comparacao)){
            if($stmt->execute()){
                return true;
            } else {
                return false;
            }

        } else {
            return false;
        }

    }

    //ler todos os arbitros para o quadro com filtros de federação e nível
    function readFiltered($from_record_num, $records_per_page, $federation_index = null, $nivel = null){
        $conditions = [];
        $params = [];

        if($federation_index !== null && $federation_index !== '' && $federation_index != 0){
            $conditions[] = "p.federacao = :federacao";
            $params[':federacao'] = (int)$federation_index;
        }

        if($nivel !== null && $nivel !== '' && $nivel !== 'todos'){
            $conditions[] = "a.nivel = :nivel";
            $params[':nivel'] = (int)$nivel;
        }

        $whereClause = !empty($conditions) ? "WHERE " . implode(" AND ", $conditions) : "";

        $query = "SELECT
                    a.id, a.nomeArbitro, a.nomeAuxiliarUm, a.nomeAuxiliarDois, a.estilo, p.sigla as siglaPais, p.bandeira as bandeiraPais, p.federacao, p.id as idPais, p.dono as idDonoPais, a.nivel, a.nascimento, FLOOR((DATEDIFF(CURDATE(), a.nascimento))/365) as idade, a.ativo 
                FROM
                    " . $this->table_name . " a
                LEFT JOIN paises p ON a.pais = p.id
                {$whereClause}
                ORDER BY
                    a.nomeArbitro ASC
                LIMIT
                    {$from_record_num}, {$records_per_page}";

        $stmt = $this->conn->prepare($query);
        foreach($params as $k => $v){
            $stmt->bindValue($k, $v, PDO::PARAM_INT);
        }
        $stmt->execute();

        return $stmt;
    }

    // contar árbitros com filtros de federação e nível
    public function countFiltered($federacao = null, $nivel = null){
        $conditions = [];
        $params = [];

        if($federacao !== null && $federacao !== '' && $federacao != 0){
            $conditions[] = "p.federacao = :federacao";
            $params[':federacao'] = (int)$federacao;
        }

        if($nivel !== null && $nivel !== '' && $nivel !== 'todos'){
            $conditions[] = "a.nivel = :nivel";
            $params[':nivel'] = (int)$nivel;
        }

        $whereClause = !empty($conditions) ? "WHERE " . implode(" AND ", $conditions) : "";

        $query = "SELECT COUNT(a.id) as total
                  FROM " . $this->table_name . " a
                  LEFT JOIN paises p ON a.pais = p.id
                  {$whereClause}";

        $stmt = $this->conn->prepare($query);
        foreach($params as $k => $v){
            $stmt->bindValue($k, $v, PDO::PARAM_INT);
        }
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ? (int)$row['total'] : 0;
    }

    // Compatibilidade com código legado
    function readAll($from_record_num, $records_per_page){
        return $this->readFiltered($from_record_num, $records_per_page, null, null);
    }

    function readFromFederation($from_record_num, $records_per_page, $federation_index){
        return $this->readFiltered($from_record_num, $records_per_page, $federation_index, null);
    }

    public function countAll($federacao = null){
        return $this->countFiltered($federacao, null);
    }

    //apagar árbitro
    function apagar($idApagar){
        $idApagar = htmlspecialchars(strip_tags($idApagar));
        $query = "DELETE FROM " . $this->table_name . " WHERE id = ?";
        $stmt = $this->conn->prepare( $query );
        $stmt->bindParam(1, $idApagar);
        if($stmt->execute()){
            return true;
        } else {
            return false;
        }

    }

    //alterar árbitro
    function alterar($idRecebida,$nomeArbitroRec,$nomeAux1Rec,$nomeAux2Rec,$estiloRec,$paisRec, $nivel, $status, $nascimento){

        $idRecebida = htmlspecialchars(strip_tags($idRecebida));
        $nomeArbitroRec = htmlspecialchars(strip_tags($nomeArbitroRec));
        $nomeAux1Rec = htmlspecialchars(strip_tags($nomeAux1Rec));
        $nomeAux2Rec = htmlspecialchars(strip_tags($nomeAux2Rec));
        $estiloRec = htmlspecialchars(strip_tags($estiloRec));
        $paisRec = htmlspecialchars(strip_tags($paisRec));
		$nivel = htmlspecialchars(strip_tags($nivel));
		$status = htmlspecialchars(strip_tags($status));
		$nascimento = htmlspecialchars(strip_tags($nascimento));

        $query = "UPDATE " . $this->table_name . " SET nomeArbitro = :nome, nomeAuxiliarUm = :aux1, nomeAuxiliarDois = :aux2, estilo = :estilo, pais = :pais, nivel = :nivel, ativo = :status, nascimento = :nascimento WHERE id = :id";
        $stmt = $this->conn->prepare( $query );

        $stmt->bindParam(":nome", $nomeArbitroRec);
        $stmt->bindParam(":aux1", $nomeAux1Rec);
        $stmt->bindParam(":aux2", $nomeAux2Rec);
        $stmt->bindParam(":estilo", $estiloRec);
        $stmt->bindParam(":pais", $paisRec);
		$stmt->bindParam(":nivel", $nivel);
		$stmt->bindParam(":status", $status);
		$stmt->bindParam(":nascimento", $nascimento);
        $stmt->bindParam(":id", $idRecebida);

        if($stmt->execute()){
            return true;
        } else {
            return false;
        }

    }

    //transpor para tabela de exportação
    function exportacao($idPais = null, $idFederacao = null){

        $idPais = $idPais !== null ? htmlspecialchars(strip_tags((string)$idPais)) : null;
        $idFederacao = $idFederacao !== null ? htmlspecialchars(strip_tags((string)$idFederacao)) : null;



        if($idPais != null){
          $subquery = " a.pais=:pais ";
        } else if($idFederacao != 0) {
          $subquery = " p.federacao=:federacao ";
        } else {
          $subquery = " 1=1 ";
        }



        $query = "SELECT a.id, CONCAT(a.nomeArbitro,' [',p.sigla,']' ) as nomeArbitro, CONCAT(a.nomeAuxiliarUm,' [',p.sigla,']' ) as nomeAuxiliarUm, CONCAT(a.nomeAuxiliarDois,' [',p.sigla,']' ) as nomeAuxiliarDois, a.estilo FROM arbitros a LEFT JOIN paises p ON a.pais = p.id WHERE " . $subquery;
        $stmt = $this->conn->prepare( $query );
        if($idPais != null){
          $stmt->bindParam(":pais", $idPais);
        } else {
          $stmt->bindParam(":federacao", $idFederacao);
        }
        $stmt->execute();

        return $stmt;

    }
	
	public function aniversario_reverso( $idade ){
        $dias = mt_rand(1,350);
        return date('Y-m-d', strtotime($idade . ' years '.$dias.' days ago'));
    }

    function randomTrio($nacionalidade, $origemNomeArbitro, $origemSobrenomeArbitro, $ocorrenciaNomeDuploArbitro, $indiceMiscigenacaoArbitro, $origemNomeAux1, $origemSobrenomeAux1, $ocorrenciaNomeDuploAux1, $indiceMiscigenacaoAux1, $origemNomeAux2, $origemSobrenomeAux2, $ocorrenciaNomeDuploAux2, $indiceMiscigenacaoAux2, $sexo){

		$idade = $this->sorteia(26,48,36);
		$this->nascimento = $this->aniversario_reverso($idade);
		
        $this->estilo = $this->sorteia(1,5);
        $this->pais = $nacionalidade;

        if($sexo != 2){
            $sexoArbitro = $sexo;
            $sexoAux1 = $sexo;
            $sexoAux2 = $sexo;
        } else {
            $sexoArbitro = $this->sorteia(0,1);
            $sexoAux1 = $this->sorteia(0,1);
            $sexoAux2 = $this->sorteia(0,1);
        }

        //nome e sobrenome

        //arbitro
        //chance de nome duplo
        $chanceNomeDuploArbitro = mt_rand(1,101);
        if($chanceNomeDuploArbitro <= $ocorrenciaNomeDuploArbitro){
            $nomeDuploArbitro = true;
        } else {
            $nomeDuploArbitro = false;
        }

        //chance de miscigenacao
        $chanceMiscigenacaoArbitro = mt_rand(0,101);
        if($chanceMiscigenacaoArbitro <= $indiceMiscigenacaoArbitro){
            $this->nomeArbitro = $this->geranomes($origemNomeArbitro, $origemSobrenomeArbitro, $nomeDuploArbitro, $sexoArbitro);
        } else {
            $this->nomeArbitro = $this->geranomes($origemNomeArbitro, $origemNomeArbitro, $nomeDuploArbitro, $sexoArbitro);
        }

        //auxiliar 1
        //chance de nome duplo
        $chanceNomeDuploAux1 = mt_rand(1,101);
        if($chanceNomeDuploAux1 <= $ocorrenciaNomeDuploAux1){
            $nomeDuploAux1 = true;
        } else {
            $nomeDuploAux1 = false;
        }

        //chance de miscigenacao
        $chanceMiscigenacaoAux1 = mt_rand(0,101);
        if($chanceMiscigenacaoAux1 <= $indiceMiscigenacaoAux1){
            $this->nomeAuxiliarUm = $this->geranomes($origemNomeAux1, $origemSobrenomeAux1, $nomeDuploAux1, $sexoAux1);
        } else {
            $this->nomeAuxiliarUm = $this->geranomes($origemNomeAux1, $origemNomeAux1, $nomeDuploAux1, $sexoAux1);
        }

        //auxiliar 2
        //chance de nome duplo
        $chanceNomeDuploAux2 = mt_rand(1,101);
        if($chanceNomeDuploAux2 <= $ocorrenciaNomeDuploAux2){
            $nomeDuploAux2 = true;
        } else {
            $nomeDuploAux2 = false;
        }

        //chance de miscigenacao
        $chanceMiscigenacaoAux2 = mt_rand(0,101);
        if($chanceMiscigenacaoAux2 <= $indiceMiscigenacaoAux2){
            $this->nomeAuxiliarDois = $this->geranomes($origemNomeAux2, $origemSobrenomeAux2, $nomeDuploAux2, $sexoAux2);
        } else {
            $this->nomeAuxiliarDois = $this->geranomes($origemNomeAux2, $origemNomeAux2, $nomeDuploAux2, $sexoAux2);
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
	
	function inserirArbitrosCompeticao($comp_id){
		
	}
	
	function read($nivelMinimo, $federacao, $pais = null){
		
	$nivelMinimo = (int)$nivelMinimo;
	$federacao = (int)$federacao;
	$pais = ($pais !== null) ? (int)$pais : 0;
	
	if($pais > 0){
		$subquery = "AND a.pais = :pais ";
		$ranqueavelClause = "";
	} else if($federacao != 0){
		$subquery = "AND p.federacao = :federacao ";
		$ranqueavelClause = " AND p.ranqueavel = 0";
	} else {
		$subquery = "";
		$ranqueavelClause = " AND p.ranqueavel = 0";
	}

    $query = "SELECT
                a.id, a.nomeArbitro, a.nomeAuxiliarUm, a.nomeAuxiliarDois, a.estilo, p.sigla as siglaPais, p.bandeira as bandeiraPais, p.id as idPais, p.dono as idDonoPais, a.nivel, a.nascimento, FLOOR((DATEDIFF(CURDATE(), a.nascimento))/365) as idade, a.ativo 
            FROM
                " . $this->table_name . " a
            LEFT JOIN paises p ON a.pais = p.id
			WHERE a.nivel >= :nivelMinimo AND a.ativo = 1 ".$subquery.$ranqueavelClause." 
            ORDER BY
                a.nomeArbitro ASC";

    $stmt = $this->conn->prepare( $query );
	$stmt->bindValue(":nivelMinimo", $nivelMinimo, PDO::PARAM_INT);
	if($pais > 0){
		$stmt->bindValue(":pais", $pais, PDO::PARAM_INT);
	} else if($federacao != 0){
		$stmt->bindValue(":federacao", $federacao, PDO::PARAM_INT);
	}
    $stmt->execute();

    return $stmt;
    
	}
	
	function createSqlite(){

        //escrever query
        $query = "INSERT INTO
                    trioarbitragem(ID, Arbitro, Auxiliar1, Auxiliar2, Estilo)
                VALUES
                    (:id,:arbitro,:auxiliar1,:auxiliar2,:estilo)
					ON CONFLICT DO NOTHING";

        $stmt = $this->conn->prepare($query);

        // posted values
		$this->id = htmlspecialchars(strip_tags((string)($this->id ?? '')));
        $this->estilo = htmlspecialchars(strip_tags((string)($this->estilo ?? '')));
		
        // bind values
		$stmt->bindParam(":id", $this->id);
        $stmt->bindParam(":arbitro", $this->nomeArbitro);
        $stmt->bindParam(":auxiliar1", $this->nomeAuxiliarUm);
        $stmt->bindParam(":auxiliar2", $this->nomeAuxiliarDois);
        $stmt->bindParam(":estilo", $this->estilo);


        if($stmt->execute()){
            return true;
        } else {
            return false;
        }

    
	}
	
	function carregarListaArbitrosSqlite(){
	
		
		$query = "SELECT ID, Arbitro, Auxiliar1, Auxiliar2, Estilo FROM trioarbitragem";
        $stmt = $this->conn->prepare( $query );

        $stmt->execute();
		return $stmt;
		
	}
	
	function getTrioArbitragem($idArbitragem){
		$idArbitragem = htmlspecialchars(strip_tags((string)($idArbitragem ?? '')));

    $query = "SELECT
                nomeArbitro, nomeAuxiliarUm, nomeAuxiliarDois  
            FROM
                " . $this->table_name . " 
			WHERE id = :id";

    $stmt = $this->conn->prepare( $query );
	$stmt->bindParam(":id",$idArbitragem);
    $stmt->execute();
	$result = $stmt->fetch(PDO::FETCH_ASSOC);
	

    return $result;
	}
}
?>
