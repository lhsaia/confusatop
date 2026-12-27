<?php
class Usuario{

    // database connection and table name
    private $conn;
    private $table_name = "usuarios";

    // object properties
    public $id;
    public $nomeusuario;
    public $nome;
    public $senha;
    public $email;
	public $emTeste;

    public function __construct($db){
        $this->conn = $db;
        $this->ensurePermissaoDb3Column();
    }

    private function ensurePermissaoDb3Column() {
        try {
            $this->conn->exec("ALTER TABLE " . $this->table_name . " ADD COLUMN IF NOT EXISTS permissao_importar_db3 TINYINT(1) NOT NULL DEFAULT 0");
        } catch (Exception $e) {
            try {
                $check = $this->conn->query("SHOW COLUMNS FROM " . $this->table_name . " LIKE 'permissao_importar_db3'");
                if ($check && $check->rowCount() == 0) {
                    $this->conn->exec("ALTER TABLE " . $this->table_name . " ADD COLUMN permissao_importar_db3 TINYINT(1) NOT NULL DEFAULT 0");
                }
            } catch (Exception $ex) {}
        }
    }

    // used by select drop-down list
    function read(){
        //select all data
        $query = "SELECT
                    id, nome
                FROM
                    " . $this->table_name . "
                ORDER BY
                    nome";

        $stmt = $this->conn->prepare( $query );
        $stmt->execute();

        return $stmt;
    }

    function passByName($name){

        $name = htmlspecialchars(strip_tags((string)$name));
        //select all data
        $query = "SELECT
                    senha, nome, admin_status, avatar
                FROM
                    " . $this->table_name . "
                WHERE
                 nomeusuario = ? OR email = ?
                LIMIT
                 0,1";

        $stmt = $this->conn->prepare( $query );
        $stmt->bindParam(1,$name);
        $stmt->bindParam(2,$name);
        $stmt->execute();

        $info_usuario = $stmt->fetch(PDO::FETCH_ASSOC);
        //$senha_usuario = $info_usuario['senha'];

        return $info_usuario;
    }

    function setId($id){
      $this->id = $id;
    }

    function getNome(){
      return $this->nome;
    }

    // used to read category name by its ID
    function readName(){

        $query = "SELECT nome FROM " . $this->table_name . " WHERE id = ? limit 0,1";

        $stmt = $this->conn->prepare( $query );
        $stmt->bindParam(1, $this->id);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $this->nome = is_array($row) && isset($row['nome']) ? $row['nome'] : null;
    }

    function password(){

        $query = "SELECT senha FROM " . $this->table_name . " WHERE id = ? limit 0,1";

        $stmt = $this->conn->prepare( $query );
        $stmt->bindParam(1, $this->id);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $this->senha = is_array($row) && isset($row['senha']) ? $row['senha'] : null;

    }


    function ID($name){

        $name = htmlspecialchars(strip_tags((string)$name));

        $query = "SELECT id FROM " . $this->table_name . " WHERE nomeusuario = ? OR email = ? limit 0,1";

        $stmt = $this->conn->prepare( $query );
        $stmt->bindParam(1, $name);
        $stmt->bindParam(2, $name);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $id_usuario = is_array($row) && isset($row['id']) ? $row['id'] : null;

        return $id_usuario;

    }

    function idByEmail($email){

        $email = htmlspecialchars(strip_tags((string)$email));

        $query = "SELECT id FROM " . $this->table_name . " WHERE email = ? limit 0,1";

        $stmt = $this->conn->prepare( $query );
        $stmt->bindParam(1, $email);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $id_usuario = is_array($row) && isset($row['id']) ? $row['id'] : null;

        return $id_usuario;

    }

    function passById($id){

        $id = htmlspecialchars(strip_tags((string)$id));
        //select all data
        $query = "SELECT
                    senha
                FROM
                    " . $this->table_name . "
                WHERE
                 id = ?
                LIMIT
                 0,1";

        $stmt = $this->conn->prepare( $query );
        $stmt->bindParam(1,$id);
        $stmt->execute();

        $senha_usuario = $stmt->fetch(PDO::FETCH_ASSOC);
        //$senha_usuario = $info_usuario['senha'];

        return $senha_usuario;
    }

    function alterarSenha($idInformada, $senhaNovaInformada){

        $idInformada = htmlspecialchars(strip_tags((string)$idInformada));

        $query = "UPDATE " . $this->table_name . " SET senha = ? WHERE id = ?";
        $stmt = $this->conn->prepare( $query );

        $stmt->bindParam(1, $senhaNovaInformada);
        $stmt->bindParam(2, $idInformada);

        if($stmt->execute()){
            return true;
        } else {
            return false;
        }
    }

    function inserir(){

                //write query
        $query = "INSERT INTO
                    " . $this->table_name . "
                SET
                    nomeusuario=:nomeusuario, senha=:senha, email=:email, nome=:nome, emTeste=:emTeste";

        $stmt = $this->conn->prepare($query);

        // posted values
        $this->nomeusuario=htmlspecialchars(strip_tags((string)$this->nomeusuario));
        $this->senha=htmlspecialchars(strip_tags((string)$this->senha));
        $this->email=htmlspecialchars(strip_tags((string)$this->email));
        $this->nome=htmlspecialchars(strip_tags((string)$this->nome));
		$this->emTeste=htmlspecialchars(strip_tags((string)$this->emTeste));

        //inserir verificação de usuario aqui
        $query_comparacao = "SELECT id FROM ". $this->table_name . " WHERE nomeusuario = ? OR email = ?";
        $stmt_comparacao = $this->conn->prepare($query_comparacao);
        $stmt_comparacao->bindParam(1, $this->nomeusuario);
        $stmt_comparacao->bindParam(2, $this->email);
        $stmt_comparacao->execute();
        $result_comp = $stmt_comparacao->fetch(PDO::FETCH_ASSOC);

        // bind values
        $stmt->bindParam(":nomeusuario", $this->nomeusuario);
        $stmt->bindParam(":senha", $this->senha);
        $stmt->bindParam(":email", $this->email);
        $stmt->bindParam(":nome", $this->nome);
		$stmt->bindParam(":emTeste", $this->emTeste);

        if($result_comp !== false){
            return false;
        } else {
            if($stmt->execute()){
                return true;
            } else {
                return false;
            }
        }

    }

    function atualizarDownload($idUsuario){

        $idUsuario = htmlspecialchars(strip_tags((string)$idUsuario));

        $query = "UPDATE " . $this->table_name . " SET ultimoDownload = NOW() WHERE id = ?";
        $stmt = $this->conn->prepare( $query );

        $stmt->bindParam(1, $idUsuario);

        $stmt->execute();
    }

    function alteracoesPosteriores($idUsuario){

        $idUsuario = htmlspecialchars(strip_tags((string)$idUsuario));

        $query = "SELECT (UNIX_TIMESTAMP(ultimaAlteracao) - UNIX_TIMESTAMP(ultimoDownload)) as tempo FROM " . $this->table_name . " WHERE id = ?";
        $stmt = $this->conn->prepare( $query );

        $stmt->bindParam(1, $idUsuario);

        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return (is_array($row) && isset($row['tempo'])) ? $row['tempo'] : 0;
    }

    function atualizarAlteracao($idUsuario){

        $idUsuario = htmlspecialchars(strip_tags((string)$idUsuario));

        $query = "UPDATE " . $this->table_name . " SET ultimaAlteracao = NOW() WHERE id = ?";
        $stmt = $this->conn->prepare( $query );

        $stmt->bindParam(1, $idUsuario);

        $stmt->execute();
    }
	
	function emTestes($idUsuario){

        $idUsuario = htmlspecialchars(strip_tags((string)$idUsuario));

        $query = "SELECT emTeste FROM " . $this->table_name . "  WHERE id = ?";
        $stmt = $this->conn->prepare( $query );

        $stmt->bindParam(1, $idUsuario);

        $stmt->execute();
		
		$result = $stmt->fetch();
		
		if($result){
			return $result[0];
		}
		return false;
				
    }
	
	function checkApiKey($apiKey){

        $apiKey = htmlspecialchars(strip_tags((string)$apiKey));

        $query = "SELECT id FROM " . $this->table_name . "  WHERE apiKey = ?";
        $stmt = $this->conn->prepare( $query );

        $stmt->bindParam(1, $apiKey);

        $stmt->execute();
		
		$result = $stmt->fetch();
		
		if($result){
			return $result[0];
		}
		
		return false;
				
    }

	function obterApiKey($userId){
		$userId = htmlspecialchars(strip_tags((string)$userId));

        $query = "SELECT apiKey FROM " . $this->table_name . " WHERE id = ? limit 0,1";

        $stmt = $this->conn->prepare( $query );
        $stmt->bindParam(1, $userId);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $apiKey = is_array($row) && isset($row['apiKey']) ? $row['apiKey'] : null;

        return $apiKey;
	
	}
	
    function gerarApiKey($userId){

        $userId = htmlspecialchars(strip_tags((string)$userId));
		
		$apiKey = implode('-', str_split(substr(strtolower(md5(microtime().rand(10000, 99999))), 0, 30), 6));

        $query = "UPDATE " . $this->table_name . " SET apiKey = ? WHERE id = ?";
        $stmt = $this->conn->prepare( $query );

        $stmt->bindParam(1, $apiKey);
        $stmt->bindParam(2, $userId);

        if($stmt->execute()){
            return $apiKey;
        } else {
            return null;
        }
    }

    public function isAdmin($userId): bool {
        $userId = (int)$userId;
        if ($userId <= 0) {
            return false;
        }

        $query = "SELECT admin_status FROM " . $this->table_name . " WHERE id = ? LIMIT 1";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$userId]);
        $status = $stmt->fetchColumn();
        return ((int)$status === 1);
    }

    public function podeImportarDb3($userId): bool {
        $userId = (int)$userId;
        if ($userId <= 0) {
            return false;
        }

        $query = "SELECT admin_status, permissao_importar_db3 FROM " . $this->table_name . " WHERE id = ? LIMIT 1";
        $stmt = $this->conn->prepare($query);
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return false;
        }

        return ((int)($row['admin_status'] ?? 0) === 1 || (int)($row['permissao_importar_db3'] ?? 0) === 1);
    }

    public function definirPermissaoDb3($userId, $status): bool {
        $userId = (int)$userId;
        $status = $status ? 1 : 0;

        $query = "UPDATE " . $this->table_name . " SET permissao_importar_db3 = ? WHERE id = ?";
        $stmt = $this->conn->prepare($query);
        return $stmt->execute([$status, $userId]);
    }

    public function listarUsuariosPermissaoDb3(): array {
        $query = "SELECT u.id, u.nomeusuario, u.nome, u.email, u.admin_status, u.permissao_importar_db3, u.avatar,
                         COUNT(p.id) as total_paises,
                         GROUP_CONCAT(p.nome ORDER BY p.nome ASC SEPARATOR ', ') as nomes_paises
                  FROM " . $this->table_name . " u
                  LEFT JOIN paises p ON p.dono = u.id AND p.ativo = 1
                  GROUP BY u.id
                  ORDER BY u.nome ASC";
        $stmt = $this->conn->query($query);
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    public function listarUsuariosStatusTeste(): array {
        $query = "SELECT u.id, u.nomeusuario, u.nome, u.email, u.admin_status, u.emTeste, u.avatar,
                         COUNT(p.id) as total_paises,
                         GROUP_CONCAT(p.nome ORDER BY p.nome ASC SEPARATOR ', ') as nomes_paises
                  FROM " . $this->table_name . " u
                  LEFT JOIN paises p ON p.dono = u.id AND p.ativo = 1
                  GROUP BY u.id
                  ORDER BY u.emTeste DESC, u.nome ASC";
        $stmt = $this->conn->query($query);
        return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    public function definirStatusTeste($userId, $emTeste): bool {
        $userId = (int)$userId;
        if ($userId <= 0) {
            return false;
        }
        $emTeste = $emTeste ? 1 : 0;

        $query = "UPDATE " . $this->table_name . " SET emTeste = ? WHERE id = ?";
        $stmt = $this->conn->prepare($query);
        $ok = $stmt->execute([$emTeste, $userId]);

        if ($ok && $emTeste === 0) {
            try {
                $stmtToken = $this->conn->prepare("SELECT mcp_token FROM " . $this->table_name . " WHERE id = ? LIMIT 1");
                $stmtToken->execute([$userId]);
                $mcpToken = $stmtToken->fetchColumn();
                if (empty($mcpToken)) {
                    $newToken = bin2hex(random_bytes(16));
                    $stmtUpdateToken = $this->conn->prepare("UPDATE " . $this->table_name . " SET mcp_token = ? WHERE id = ?");
                    $stmtUpdateToken->execute([$newToken, $userId]);
                }
            } catch (\Throwable $e) {
            }
        }

        return $ok;
    }

}
?>
