<?php
class Jogador{

    // conexão de banco de dados e nome da tabela
    private $conn;
    private $table_name = "jogador";

    // object properties
    public $id;
    public $ultimo_erro = '';
    public $nomeJogador;
    public $nascimento;
    public $mentalidade;
    public $cobradorFalta;
    public $pais;
    public $condicao;
    public $stringPosicoes;
    public $valor;
    public $nivel;
    public $marcacao;
    public $desarme;
    public $visaoJogo;
    public $movimentacao;
    public $cruzamentos;
    public $cabeceamento;
    public $tecnica;
    public $controleBola;
    public $finalizacao;
    public $faroGol;
    public $velocidade;
    public $forca;
    public $reflexos;
    public $seguranca;
    public $saidas;
    public $jogoAereo;
    public $lancamentos;
    public $defesaPenaltis;
    public $determinacao;
    public $determinacaoOriginal;
    public $sexo;
    public $progressao;
    public $externalID;
    private static $schemaChecked = false;

    public function __construct($db){
        $this->conn = $db;
        if (!self::$schemaChecked) {
            $this->ensureDataFalecimentoColumn();
            $this->ensureExternalIDColumn();
            $this->ensureExtraPerfis();
            self::$schemaChecked = true;
        }
    }

    /**
     * Garante idempotentemente os perfis extras na tabela `perfis`.
     */
    private function ensureExtraPerfis() {
        try {
            require_once dirname(__DIR__) . '/lib/aderencia_jogador.php';
            $extras = aderencia_perfis_extras();
            if (empty($extras)) {
                return;
            }

            $stmtExist = $this->conn->query("SELECT nome FROM perfis");
            if (!$stmtExist) {
                return;
            }
            $existentes = [];
            while ($row = $stmtExist->fetch(PDO::FETCH_ASSOC)) {
                if (!empty($row['nome'])) {
                    $existentes[trim((string)$row['nome'])] = true;
                }
            }

            $faltantes = [];
            foreach ($extras as $extra) {
                if (!isset($existentes[$extra['nome']])) {
                    $faltantes[] = $extra;
                }
            }
            if (empty($faltantes)) {
                return;
            }

            $incluirSoma = false;
            $checkSoma = $this->conn->query("SHOW COLUMNS FROM perfis LIKE 'soma'");
            if ($checkSoma && ($colInfo = $checkSoma->fetch(PDO::FETCH_ASSOC))) {
                $extraCol = strtoupper((string)($colInfo['Extra'] ?? ''));
                if (strpos($extraCol, 'GENERATED') === false && strpos($extraCol, 'VIRTUAL') === false && strpos($extraCol, 'STORED') === false) {
                    $incluirSoma = true;
                }
            }

            $cols = [
                'nome', 'reflexos', 'seguranca', 'saidas', 'jogoAereo', 'lancamentos', 'defesaPenaltis',
                'marcacao', 'visaoJogo', 'cruzamentos', 'tecnica', 'finalizacao', 'velocidade',
                'desarme', 'movimentacao', 'cabeceamento', 'controleBola', 'faroGol', 'forca'
            ];
            if ($incluirSoma) {
                $cols[] = 'soma';
            }

            $placeholders = array_map(function($c) { return ':' . $c; }, $cols);
            $sql = "INSERT INTO perfis (`" . implode('`, `', $cols) . "`) VALUES (" . implode(', ', $placeholders) . ")";
            $stmtIns = $this->conn->prepare($sql);

            foreach ($faltantes as $perfil) {
                foreach ($cols as $c) {
                    if ($c === 'nome') {
                        $stmtIns->bindValue(':nome', $perfil['nome']);
                    } else {
                        $stmtIns->bindValue(':' . $c, (int)($perfil[$c] ?? 0), PDO::PARAM_INT);
                    }
                }
                $stmtIns->execute();
            }
        } catch (Throwable $e) {
            // Silencioso para não interromper fluxos caso a tabela perfis não esteja acessível
        }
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
    }

    // criar trio de arbitragem
    function create($fromScratch = null){


        $subquery = ", Valor=:valor, externalID=:externalID";
        $this->valor = htmlspecialchars(strip_tags((string)($this->valor ?? '')));

        $this->progressao = $this->randomProgressao();

        $this->condicao = "true";

        //escrever query
        $query = "INSERT INTO
                    " . $this->table_name . "
                SET
                    Nome=:nomeJogador, Nascimento=:nascimento, Mentalidade=:mentalidade, CobradorFalta=:cobradorFalta, Pais=:pais, Condicao=:condicao, StringPosicoes=:stringPosicoes, Nivel=:nivel, Marcacao=:marcacao, Desarme=:desarme, VisaoJogo=:visaoJogo, Movimentacao=:movimentacao, Cruzamentos=:cruzamentos, Cabeceamento=:cabeceamento, Tecnica=:tecnica, ControleBola=:controleBola, Finalizacao=:finalizacao, FaroGol=:faroGol, Velocidade=:velocidade, Forca=:forca, Reflexos=:reflexos, Seguranca=:seguranca, Saidas=:saidas, JogoAereo=:jogoAereo, Lancamentos=:lancamentos, DefesaPenaltis=:defesaPenaltis, Determinacao=:determinacao, DeterminacaoOriginal=:determinacaoOriginal, Sexo=:sexo, Progressao=:progressao " . $subquery;

        $stmt = $this->conn->prepare($query);

        // posted values
        $this->nomeJogador = trim(html_entity_decode(strip_tags((string)($this->nomeJogador ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $this->nascimento = htmlspecialchars(strip_tags((string)($this->nascimento ?? '')));
        $this->mentalidade = htmlspecialchars(strip_tags((string)($this->mentalidade ?? '')));
        $this->cobradorFalta = htmlspecialchars(strip_tags((string)($this->cobradorFalta ?? '')));
        $this->pais = htmlspecialchars(strip_tags((string)($this->pais ?? '')));
        $this->condicao = htmlspecialchars(strip_tags((string)($this->condicao ?? '')));
        $this->stringPosicoes = htmlspecialchars(strip_tags((string)($this->stringPosicoes ?? '')));
        $this->nivel = htmlspecialchars(strip_tags((string)($this->nivel ?? '')));
        $this->sexo = htmlspecialchars(strip_tags((string)($this->sexo ?? '')));

        //atributos de jogador de linha
        $this->marcacao = htmlspecialchars(strip_tags((string)($this->marcacao ?? '')));
        $this->desarme = htmlspecialchars(strip_tags((string)($this->desarme ?? '')));
        $this->visaoJogo = htmlspecialchars(strip_tags((string)($this->visaoJogo ?? '')));
        $this->movimentacao = htmlspecialchars(strip_tags((string)($this->movimentacao ?? '')));
        $this->cruzamentos = htmlspecialchars(strip_tags((string)($this->cruzamentos ?? '')));
        $this->cabeceamento = htmlspecialchars(strip_tags((string)($this->cabeceamento ?? '')));
        $this->tecnica = htmlspecialchars(strip_tags((string)($this->tecnica ?? '')));
        $this->controleBola = htmlspecialchars(strip_tags((string)($this->controleBola ?? '')));
        $this->finalizacao = htmlspecialchars(strip_tags((string)($this->finalizacao ?? '')));
        $this->faroGol = htmlspecialchars(strip_tags((string)($this->faroGol ?? '')));
        $this->velocidade = htmlspecialchars(strip_tags((string)($this->velocidade ?? '')));
        $this->forca = htmlspecialchars(strip_tags((string)($this->forca ?? '')));

        //atributos de goleiro
        $this->reflexos = htmlspecialchars(strip_tags((string)($this->reflexos ?? '')));
        $this->seguranca = htmlspecialchars(strip_tags((string)($this->seguranca ?? '')));
        $this->saidas = htmlspecialchars(strip_tags((string)($this->saidas ?? '')));
        $this->jogoAereo = htmlspecialchars(strip_tags((string)($this->jogoAereo ?? '')));
        $this->lancamentos = htmlspecialchars(strip_tags((string)($this->lancamentos ?? '')));
        $this->defesaPenaltis = htmlspecialchars(strip_tags((string)($this->defesaPenaltis ?? '')));

        //atributos mistos
        $this->determinacao = htmlspecialchars(strip_tags((string)($this->determinacao ?? '')));
        $this->determinacaoOriginal = htmlspecialchars(strip_tags((string)($this->determinacaoOriginal ?? '')));

        if($this->valor == 0){
            $stmt->bindValue(":valor", $this->calcularPasse());
        } else {
            $stmt->bindValue(":valor", $this->valor);
        }

        // bind values
        $stmt->bindParam(":nomeJogador", $this->nomeJogador);
        if($fromScratch != null){
            $stmt->bindValue(":nascimento", $this->nascimento);
        } else {
            $stmt->bindValue(":nascimento", $this->aniversario_reverso($this->nascimento));
        }

        $stmt->bindParam(":mentalidade", $this->mentalidade);
        $stmt->bindParam(":cobradorFalta", $this->cobradorFalta);
        $stmt->bindParam(":pais", $this->pais);
        $stmt->bindParam(":condicao", $this->condicao);
        $stmt->bindParam(":stringPosicoes", $this->stringPosicoes);
        $stmt->bindParam(":nivel", $this->nivel);
        $stmt->bindParam(":marcacao", $this->marcacao);
        $stmt->bindParam(":desarme", $this->desarme);
        $stmt->bindParam(":visaoJogo", $this->visaoJogo);
        $stmt->bindParam(":movimentacao", $this->movimentacao);
        $stmt->bindParam(":cruzamentos", $this->cruzamentos);
        $stmt->bindParam(":cabeceamento", $this->cabeceamento);
        $stmt->bindParam(":tecnica", $this->tecnica);
        $stmt->bindParam(":controleBola", $this->controleBola);
        $stmt->bindParam(":finalizacao", $this->finalizacao);
        $stmt->bindParam(":faroGol", $this->faroGol);
        $stmt->bindParam(":velocidade", $this->velocidade);
        $stmt->bindParam(":forca", $this->forca);
        $stmt->bindParam(":reflexos", $this->reflexos);
        $stmt->bindParam(":seguranca", $this->seguranca);
        $stmt->bindParam(":saidas", $this->saidas);
        $stmt->bindParam(":jogoAereo", $this->jogoAereo);
        $stmt->bindParam(":lancamentos", $this->lancamentos);
        $stmt->bindParam(":defesaPenaltis", $this->defesaPenaltis);
        $stmt->bindParam(":determinacao", $this->determinacao);
        $stmt->bindParam(":determinacaoOriginal", $this->determinacaoOriginal);
        $stmt->bindParam(":sexo", $this->sexo);
        $stmt->bindParam(":progressao", $this->progressao);
        $extVal = ($this->externalID !== null && $this->externalID !== '') ? (int)$this->externalID : null;
        $stmt->bindValue(":externalID", $extVal, $extVal !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);

        if($stmt->execute()){
            $this->id = (int)$this->conn->lastInsertId();
            return true;
        } else {
            return false;
        }

    }

    function updateImported($idJogador, $fromScratch = null){
        $this->id = (int)$idJogador;
        $subquery = ", Valor=:valor";
        if(isset($this->externalID)){
            $subquery .= ", externalID=:externalID";
        }
        $this->valor = htmlspecialchars(strip_tags((string)($this->valor ?? '')));
        $this->condicao = "true";

        $query = "UPDATE " . $this->table_name . "
                SET
                    Nome=:nomeJogador, Nascimento=:nascimento, Mentalidade=:mentalidade, CobradorFalta=:cobradorFalta, Pais=:pais, Condicao=:condicao, StringPosicoes=:stringPosicoes, Nivel=:nivel, Marcacao=:marcacao, Desarme=:desarme, VisaoJogo=:visaoJogo, Movimentacao=:movimentacao, Cruzamentos=:cruzamentos, Cabeceamento=:cabeceamento, Tecnica=:tecnica, ControleBola=:controleBola, Finalizacao=:finalizacao, FaroGol=:faroGol, Velocidade=:velocidade, Forca=:forca, Reflexos=:reflexos, Seguranca=:seguranca, Saidas=:saidas, JogoAereo=:jogoAereo, Lancamentos=:lancamentos, DefesaPenaltis=:defesaPenaltis, Determinacao=:determinacao, DeterminacaoOriginal=:determinacaoOriginal, Sexo=:sexo " . $subquery . "
                WHERE ID = :idJogador";

        $stmt = $this->conn->prepare($query);

        $this->nomeJogador = trim(html_entity_decode(strip_tags((string)($this->nomeJogador ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $this->nascimento = htmlspecialchars(strip_tags((string)($this->nascimento ?? '')));
        $this->mentalidade = htmlspecialchars(strip_tags((string)($this->mentalidade ?? '')));
        $this->cobradorFalta = htmlspecialchars(strip_tags((string)($this->cobradorFalta ?? '')));
        $this->pais = htmlspecialchars(strip_tags((string)($this->pais ?? '')));
        $this->condicao = htmlspecialchars(strip_tags((string)($this->condicao ?? '')));
        $this->stringPosicoes = htmlspecialchars(strip_tags((string)($this->stringPosicoes ?? '')));
        $this->nivel = htmlspecialchars(strip_tags((string)($this->nivel ?? '')));
        $this->sexo = htmlspecialchars(strip_tags((string)($this->sexo ?? '')));

        $this->marcacao = htmlspecialchars(strip_tags((string)($this->marcacao ?? '')));
        $this->desarme = htmlspecialchars(strip_tags((string)($this->desarme ?? '')));
        $this->visaoJogo = htmlspecialchars(strip_tags((string)($this->visaoJogo ?? '')));
        $this->movimentacao = htmlspecialchars(strip_tags((string)($this->movimentacao ?? '')));
        $this->cruzamentos = htmlspecialchars(strip_tags((string)($this->cruzamentos ?? '')));
        $this->cabeceamento = htmlspecialchars(strip_tags((string)($this->cabeceamento ?? '')));
        $this->tecnica = htmlspecialchars(strip_tags((string)($this->tecnica ?? '')));
        $this->controleBola = htmlspecialchars(strip_tags((string)($this->controleBola ?? '')));
        $this->finalizacao = htmlspecialchars(strip_tags((string)($this->finalizacao ?? '')));
        $this->faroGol = htmlspecialchars(strip_tags((string)($this->faroGol ?? '')));
        $this->velocidade = htmlspecialchars(strip_tags((string)($this->velocidade ?? '')));
        $this->forca = htmlspecialchars(strip_tags((string)($this->forca ?? '')));

        $this->reflexos = htmlspecialchars(strip_tags((string)($this->reflexos ?? '')));
        $this->seguranca = htmlspecialchars(strip_tags((string)($this->seguranca ?? '')));
        $this->saidas = htmlspecialchars(strip_tags((string)($this->saidas ?? '')));
        $this->jogoAereo = htmlspecialchars(strip_tags((string)($this->jogoAereo ?? '')));
        $this->lancamentos = htmlspecialchars(strip_tags((string)($this->lancamentos ?? '')));
        $this->defesaPenaltis = htmlspecialchars(strip_tags((string)($this->defesaPenaltis ?? '')));

        $this->determinacao = htmlspecialchars(strip_tags((string)($this->determinacao ?? '')));
        $this->determinacaoOriginal = htmlspecialchars(strip_tags((string)($this->determinacaoOriginal ?? '')));

        if($this->valor == 0){
            $stmt->bindValue(":valor", $this->calcularPasse());
        } else {
            $stmt->bindValue(":valor", $this->valor);
        }

        $stmt->bindParam(":idJogador", $idJogador);
        $stmt->bindParam(":nomeJogador", $this->nomeJogador);
        if($fromScratch != null){
            $stmt->bindValue(":nascimento", $this->nascimento);
        } else {
            $stmt->bindValue(":nascimento", $this->aniversario_reverso($this->nascimento));
        }

        $stmt->bindParam(":mentalidade", $this->mentalidade);
        $stmt->bindParam(":cobradorFalta", $this->cobradorFalta);
        $stmt->bindParam(":pais", $this->pais);
        $stmt->bindParam(":condicao", $this->condicao);
        $stmt->bindParam(":stringPosicoes", $this->stringPosicoes);
        $stmt->bindParam(":nivel", $this->nivel);
        $stmt->bindParam(":marcacao", $this->marcacao);
        $stmt->bindParam(":desarme", $this->desarme);
        $stmt->bindParam(":visaoJogo", $this->visaoJogo);
        $stmt->bindParam(":movimentacao", $this->movimentacao);
        $stmt->bindParam(":cruzamentos", $this->cruzamentos);
        $stmt->bindParam(":cabeceamento", $this->cabeceamento);
        $stmt->bindParam(":tecnica", $this->tecnica);
        $stmt->bindParam(":controleBola", $this->controleBola);
        $stmt->bindParam(":finalizacao", $this->finalizacao);
        $stmt->bindParam(":faroGol", $this->faroGol);
        $stmt->bindParam(":velocidade", $this->velocidade);
        $stmt->bindParam(":forca", $this->forca);
        $stmt->bindParam(":reflexos", $this->reflexos);
        $stmt->bindParam(":seguranca", $this->seguranca);
        $stmt->bindParam(":saidas", $this->saidas);
        $stmt->bindParam(":jogoAereo", $this->jogoAereo);
        $stmt->bindParam(":lancamentos", $this->lancamentos);
        $stmt->bindParam(":defesaPenaltis", $this->defesaPenaltis);
        $stmt->bindParam(":determinacao", $this->determinacao);
        $stmt->bindParam(":determinacaoOriginal", $this->determinacaoOriginal);
        $stmt->bindParam(":sexo", $this->sexo);
        if(isset($this->externalID)){
            $extVal = ($this->externalID !== null && $this->externalID !== '') ? (int)$this->externalID : null;
            $stmt->bindValue(":externalID", $extVal, $extVal !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
        }

        if($stmt->execute()){
            $this->id = (int)$idJogador;
            return true;
        } else {
            return false;
        }
    }

    //ler todos os jogadores para o quadro
function readAll($from_record_num, $records_per_page, $dono = null){

    //ver se é por dono ou geral
    if($dono === null){
        $sub_query_inicio = "";
        $sub_query_fim = "";
    } else {
        $sub_query_inicio = "SELECT * FROM (";
        $sub_query_fim = ") t1 WHERE idDonoPais = ? OR (
            (idDonoPais IS NULL OR idDonoPais = 0)
            AND (
                donoClubeVinculado = ? 
                OR ID IN (
                    SELECT cj.jogador 
                    FROM contratos_jogador cj 
                    LEFT JOIN clube cl ON cj.clube = cl.id 
                    LEFT JOIN paises pl ON cl.Pais = pl.id 
                    WHERE pl.dono = ?
                )
            )
        ) ORDER BY Nome ASC";

    }

$query = $sub_query_inicio. "SELECT tf.ID, tf.Nome, tf.Nascimento, tf.Mentalidade, tf.CobradorFalta, tf.StringPosicoes, tf.valor, tf.Nivel, tf.disponibilidade, tf.idPais, tf.idDonoPais, tf.siglaPais, tf.bandeiraPais, tf.posicaoBase as posicaoBase, tf.titularidade, b.Nome as clubeVinculado, d.Nome as clubeEmprestimo, f.Nome as clubeSelecao, tf.determinacaoOriginal, tf.sexo, b.Escudo as escudoClubeVinculado, b.ID as idClubeVinculado, tf.Idade, q.dono as donoClubeVinculado FROM ( SELECT
            a.ID, a.Nome, a.Nascimento, m.Nome as Mentalidade, r.Nome as CobradorFalta, a.StringPosicoes, a.valor, a.Nivel, a.disponibilidade, p.id as idPais, p.dono as idDonoPais, p.sigla as siglaPais, p.bandeira as bandeiraPais, c.clube as clubeVinculado, e.clube as clubeEmprestimo, s.clube as clubeSelecao, c.posicaoBase as posicaoBase, c.titularidade, a.Sexo as sexo, a.determinacaoOriginal, FLOOR((DATEDIFF(CURDATE(), a.Nascimento))/365) as Idade
        FROM
            " . $this->table_name . " a
        LEFT JOIN paises p ON a.Pais = p.id
        LEFT JOIN contratos_jogador c ON a.ID = c.jogador AND c.tipoContrato = 0
        LEFT JOIN contratos_jogador e ON a.ID = e.jogador AND e.tipoContrato = 1
        LEFT JOIN contratos_jogador s ON a.ID = s.jogador AND s.tipoContrato = 2
        LEFT JOIN mentalidade m ON a.Mentalidade = m.ID
        LEFT JOIN cobrador r ON a.CobradorFalta = r.ID
          ) tf
        LEFT JOIN clube b ON tf.clubeVinculado = b.id
        LEFT JOIN clube d ON tf.clubeEmprestimo = d.id
        LEFT JOIN clube f ON tf.clubeSelecao = f.id
        LEFT JOIN paises q ON b.Pais = q.id
        ORDER BY
            tf.Nome ASC ".$sub_query_fim."
        LIMIT
            {$from_record_num}, {$records_per_page}";



$stmt = $this->conn->prepare( $query );
if($dono === null){
} else {
    $stmt->bindParam(1, $dono);
    $stmt->bindParam(2, $dono);
    $stmt->bindParam(3, $dono);
}
$stmt->execute();

return $stmt;
}

       // used for paging products
       public function countAll($dono = null){

        $dono = ($dono !== null && $dono !== '') ? htmlspecialchars(strip_tags((string)$dono)) : null;

        if($dono == null){

           $query = "SELECT id FROM " . $this->table_name . "";

        } else {
            $query =    "SELECT a.id
                        FROM " . $this->table_name . " a
                         LEFT JOIN paises p ON a.pais = p.id
                          WHERE p.dono = {$dono} OR (
                              (p.dono IS NULL OR p.dono = 0)
                              AND a.id IN (
                                  SELECT cj.jogador 
                                  FROM contratos_jogador cj 
                                  LEFT JOIN clube cl ON cj.clube = cl.id 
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

    //alterar jogador
    function alterar($idRecebida,$nomeJogadorRec,$nomeAux1Rec,$nomeAux2Rec,$cobradorFaltaRec,$paisRec = 0){

        // $idRecebida = htmlspecialchars(strip_tags($idRecebida));
        // $nomeJogadorRec = htmlspecialchars(strip_tags($nomeJogadorRec));
        // $nomeAux1Rec = htmlspecialchars(strip_tags($nomeAux1Rec));
        // $nomeAux2Rec = htmlspecialchars(strip_tags($nomeAux2Rec));
        // $cobradorFaltaRec = htmlspecialchars(strip_tags($cobradorFaltaRec));
        // $paisRec = htmlspecialchars(strip_tags($paisRec));

        // $query = "UPDATE " . $this->table_name . " SET nomeJogador = ?, nascimento = ?, mentalidade = ?, cobradorFalta = ?, pais = ? WHERE id = ?";
        // $stmt = $this->conn->prepare( $query );

        // $stmt->bindParam(1, $nomeJogadorRec);
        // $stmt->bindParam(2, $nomeAux1Rec);
        // $stmt->bindParam(3, $nomeAux2Rec);
        // $stmt->bindParam(4, $cobradorFaltaRec);
        // $stmt->bindParam(5, $paisRec);
        // $stmt->bindParam(6, $idRecebida);

        // if($stmt->execute()){
        //     return true;
        // } else {
        //     return false;
        // }

    }

    //transferir jogador
    function transferir($idJogador,$idClubeDestino,$isCapitao = 0,$isPenalti = 0,$titularidade = 0, $posicaoBase = 0, $tipoTransferencia = 0,$prazo = 0,$valor = null){
        if (empty($prazo) || $prazo === 0 || $prazo === "0") {
            $prazo = '0000-00-00';
        }
        if (empty($posicaoBase) || $posicaoBase === '') {
            $posicaoBase = 0;
        }

        //sistema F+
        if($valor === null){
            $preco = 0;
            $passeJogador = $this->calcularPasse($idJogador);
            $salario = $this->calcularSalario($passeJogador);
            $alterarPasse = true;
            $querySalario = "salario=:salarioNovo,";
            $querySalario2 = "salario=:salario,";
        } else if($valor === 0){
            $preco = 0;
            $alterarPasse = false;
            $querySalario = "";
            $querySalario2 = "";
            $stmt_val = $this->conn->prepare("SELECT valor FROM jogador WHERE ID = ?");
            $stmt_val->execute([$idJogador]);
            $passeJogador = (float)$stmt_val->fetchColumn();
            if ($passeJogador <= 0) {
                $passeJogador = $this->calcularPasse($idJogador);
            }
            $salario = $this->calcularSalario($passeJogador);
        } else {
            $preco = $valor;
            $passeJogador = $valor;
            $salario = $this->calcularSalario($passeJogador);
            $alterarPasse = true;
            $querySalario = "salario=:salarioNovo,";
            $querySalario2 = "salario=:salario,";
        }

        $error_count = 0;



        //verificar origem do jogador, se existir
        $query_origem = "SELECT clube FROM contratos_jogador WHERE jogador=:jogador AND tipoContrato=:tipoContrato";

        $stmt = $this->conn->prepare( $query_origem );
        $stmt->bindParam(":jogador", $idJogador);
        $stmt->bindParam(":tipoContrato", $tipoTransferencia);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if($row == false){
            $origemJogador = 0;
        } else {
            $origemJogador = $row['clube'];
        }



        $clubeVinculadoVal = ($tipoTransferencia == 1) ? $idClubeDestino : 0;

        $query_contrato = "INSERT INTO
                    contratos_jogador
                SET
                    jogador=:jogador, clube=:clube, encerramento=:encerramento, tipoContrato=:tipoContrato, salario=:salario, capitao=:capitao, cobrancaPenalti=:cobrancaPenalti, titularidade=:titularidade, posicaoBase=:posicaoBase, ModificadorNivel=0, clubeVinculado=:clubeVinculado
                ON DUPLICATE KEY UPDATE
                    ".$querySalario." clube=:clubeNovo, encerramento=:encerramentoNovo, capitao=:capitaoNovo, cobrancaPenalti=:cobrancaPenaltiNovo, titularidade=:titularidadeNovo, posicaoBase=:posicaoBaseNovo, clubeVinculado=:clubeVinculadoNovo";
        $stmt = $this->conn->prepare( $query_contrato );
        $stmt->bindParam(":jogador", $idJogador);
        $stmt->bindParam(":tipoContrato", $tipoTransferencia);
        $stmt->bindParam(":clube", $idClubeDestino);
        $stmt->bindParam(":clubeVinculado", $clubeVinculadoVal);
        $stmt->bindParam(":clubeVinculadoNovo", $clubeVinculadoVal);
        $stmt->bindParam(":encerramento", $prazo);
        $stmt->bindParam(":clubeNovo", $idClubeDestino);
        $stmt->bindParam(":encerramentoNovo", $prazo);
        $stmt->bindParam(":salario",$salario);
        if($valor !== 0){
            $stmt->bindParam(":salarioNovo",$salario);
        }
        $stmt->bindParam(":capitao", $isCapitao);
        $stmt->bindParam(":cobrancaPenalti", $isPenalti);
        $stmt->bindParam(":titularidade", $titularidade);
        $stmt->bindParam(":titularidadeNovo", $titularidade);
        $stmt->bindParam(":posicaoBase", $posicaoBase);
        $stmt->bindParam(":posicaoBaseNovo", $posicaoBase);
        $stmt->bindParam(":capitaoNovo", $isCapitao);
        $stmt->bindParam(":cobrancaPenaltiNovo", $isPenalti);
        if($stmt->execute()){

        } else {
            $error_count++;
        }

        if ((int)$origemJogador !== (int)$idClubeDestino) {
            $query_transferencia = "INSERT INTO transferencias
                                SET
                                    jogador=:jogador, clubeOrigem=:clubeOrigem, clubeDestino=:clube, valor=:valor, tipoTransferencia=:tipoTransferencia, status_execucao=1, emprestimo=0, encerramento='0000-00-00'";
            $stmt = $this->conn->prepare( $query_transferencia );
            $stmt->bindParam(":jogador", $idJogador);
            $stmt->bindParam(":tipoTransferencia", $tipoTransferencia);
            $stmt->bindParam(":clube", $idClubeDestino);
            $stmt->bindParam(":valor", $preco);
            $stmt->bindParam(":clubeOrigem", $origemJogador);
            if($stmt->execute()){
                $idNovaTransferencia = (int)$this->conn->lastInsertId();
                if ($idNovaTransferencia > 0 && (int)$origemJogador > 0 && (int)$idClubeDestino > 0) {
                    try {
                        require_once __DIR__ . '/transfer.php';
                        $transObj = new Transfer($this->conn);
                        if ($transObj->carregarPorId($idNovaTransferencia)) {
                            $transObj->notificarDiscord();
                        }
                    } catch (\Throwable $e) {
                        error_log("[Discord Webhook] Erro ao notificar no transferir: " . $e->getMessage());
                    }
                }
            } else {
                $error_count++;
            }

            if ($error_count == 0 && (int)$tipoTransferencia === 0) {
                $this->limparSuspensoesClube($idJogador);
            }
        }

        if($alterarPasse){
            $query_valor = "UPDATE jogador SET valor = ?, disponibilidade = 0 WHERE id = ?";
            $stmt = $this->conn->prepare($query_valor);
            $stmt->bindParam(1,$passeJogador);
            $stmt->bindParam(2,$idJogador);
            if($stmt->execute()){

            } else {
                $error_count++;
            }
        } else {
			$query_valor = "UPDATE jogador SET disponibilidade = 0 WHERE id = ?";
            $stmt = $this->conn->prepare($query_valor);
            $stmt->bindParam(1,$idJogador);
            if($stmt->execute()){

            } else {
                $error_count++;
            }
		}

        if($error_count > 0){
            return false;
        } else {
            return true;
        }

    }

    /**
     * Limpa suspensões e cartões amarelos acumulados em competições de clubes (tipo_times = 0)
     * quando o jogador muda de clube, preservando lesões (lesionado_ate) e suspensões de seleções (tipo_times = 1).
     */
    public function limparSuspensoesClube($idJogador) {
        $idJogador = (int)$idJogador;
        if ($idJogador <= 0) {
            return;
        }
        try {
            $query = "UPDATE competicao_suspensos cs
                      LEFT JOIN competicao_opcoes co ON cs.id_competicao = co.id_competicao
                      SET cs.suspenso = 0, cs.jogos_restantes = 0, cs.cartoes_amarelos = 0
                      WHERE cs.id_jogador = :idJog
                        AND COALESCE(co.tipo_times, 0) = 0";
            $stmt = $this->conn->prepare($query);
            $stmt->bindValue(':idJog', $idJogador, PDO::PARAM_INT);
            $stmt->execute();
        } catch (\Throwable $e) {
            error_log("Erro ao limpar suspensões de clube do jogador #{$idJogador}: " . $e->getMessage());
        }
    }

    //propor transferencia
    function proporTransferencia($idJogador, $clubeOrigem, $clubeDestino, $valor, $tipoTransferencia = 0, $tipoTransacao = 0, $fimContrato = 0, $mensagem = null, $remetenteNome = null){
        
        //verificar vinculo atual
        $query_check_vinculo = "SELECT tipoContrato, clubeVinculado, clube FROM contratos_jogador WHERE jogador = :jogador AND tipoContrato = 0";
        $stmt_check_vinculo = $this->conn->prepare($query_check_vinculo);
        $stmt_check_vinculo->bindParam(":jogador", $idJogador);
        $stmt_check_vinculo->execute();
        $result_check_vinculo = $stmt_check_vinculo->fetch(PDO::FETCH_ASSOC);
        
        if($result_check_vinculo) {
            $cVinc = (int)($result_check_vinculo['clubeVinculado'] ?? 0);
            $cAtual = (int)($result_check_vinculo['clube'] ?? 0);
            $estaEmprestado = ($cVinc !== 0 && $cVinc !== $cAtual);
            
            // Se está emprestado, permite venda e extensão, mas barra novo empréstimo
            if ($estaEmprestado) {
                if ($tipoTransacao == 2) {
                    return false;
                }
            } else {
                // Para não-emprestados, verifica se quem propõe é o dono real
                $donoNormal = ($cVinc === 0 || $cVinc === $cAtual) && ($cAtual == $clubeOrigem);
                if (!$donoNormal && $clubeOrigem != 0) {
                    return false;
                }
            }
        }
        
        if($tipoTransacao == 2){
            $emprestimo = 1;
        } else if ($tipoTransacao == 3){
            $emprestimo = 2; // Extensão de Empréstimo
        } else {
            $emprestimo = 0;
        }
        
        if ($fimContrato == '' || $fimContrato == 0) {
            $fimContrato = '0000-00-00';
        }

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

        $query_transferencia = "INSERT INTO transferencias
        SET
            jogador=:jogador, clubeOrigem=:clubeOrigem, clubeDestino=:clube, valor=:valor, tipoTransferencia=:tipoTransferencia, status_execucao=0, encerramento=:encerramento, emprestimo=:emprestimo, mensagens=:mensagens";
        $stmt = $this->conn->prepare( $query_transferencia );
        $stmt->bindParam(":jogador", $idJogador);
        $stmt->bindParam(":tipoTransferencia", $tipoTransferencia);
        $stmt->bindParam(":clube", $clubeDestino);
        $stmt->bindParam(":valor", $valor);
        $stmt->bindParam(":clubeOrigem", $clubeOrigem);
        $stmt->bindParam(":encerramento", $fimContrato);
        $stmt->bindParam(":emprestimo", $emprestimo);
        $stmt->bindParam(":mensagens", $mensagensJson);

        if($stmt->execute()){
            return true;
        } else {
            return false;
        }
    }

    //encerrar contrato
    function encerrarContrato($idJogador, $idClube){

    }

    //alterar titularidade
    function alterarTitularidade($idJogador, $idClube){

    }

    public function aniversario_reverso( $idade ){
        $dias = mt_rand(1,350);
        return date('Y-m-d', strtotime($idade . ' years '.$dias.' days ago'));
    }

    function calcularSalario($passe, $percentual = null){
        if ($percentual === null) {
            if (isset($_SESSION['user_id']) && !empty($_SESSION['user_id'])) {
                $params = $this->obterParametrosValores($_SESSION['user_id']);
                $multiplicador = ((float)($params['percentual_salario'] ?? 0.5)) / 100.0;
            } else {
                $multiplicador = 0.005;
            }
        } else {
            $multiplicador = ((float)$percentual) / 100.0;
        }
        $salario = $passe * $multiplicador;
        return $salario;
    }

    function readOne($idJogador){
        $idJogador = htmlspecialchars(strip_tags($idJogador));

        $query = "SELECT Nivel as nivel, FLOOR((DATEDIFF(CURDATE(), Nascimento))/365) as idade, CobradorFalta as cobradorFalta, StringPosicoes as stringPosicoes FROM jogador WHERE ID = ? LIMIT 0,1";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(1,$idJogador);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result;
    }

    function ensureParametrosValoresTable(){
        try {
            $sql = "CREATE TABLE IF NOT EXISTS `usuario_parametros_valores` ("
                . " `user_id` INT PRIMARY KEY,"
                . " `percentual_salario` DECIMAL(5,3) DEFAULT 0.500,"
                . " `mult_idade_ate20` DECIMAL(5,2) DEFAULT 1.30,"
                . " `mult_idade_21_22` DECIMAL(5,2) DEFAULT 1.15,"
                . " `mult_idade_23_28` DECIMAL(5,2) DEFAULT 1.00,"
                . " `mult_idade_29_30` DECIMAL(5,2) DEFAULT 0.90,"
                . " `mult_idade_31_40` DECIMAL(5,2) DEFAULT 0.80,"
                . " `mult_idade_41_mais` DECIMAL(5,2) DEFAULT 0.50,"
                . " `bonus_falta` DECIMAL(5,2) DEFAULT 1.08,"
                . " `fator_global` DECIMAL(6,2) DEFAULT 1.00,"
                . " `ajuste_goleiro` DECIMAL(5,2) DEFAULT 1.00,"
                . " `ajuste_lateral` DECIMAL(5,2) DEFAULT 1.00,"
                . " `ajuste_zagueiro` DECIMAL(5,2) DEFAULT 1.00,"
                . " `ajuste_ala` DECIMAL(5,2) DEFAULT 1.00,"
                . " `ajuste_volante` DECIMAL(5,2) DEFAULT 1.00,"
                . " `ajuste_meia` DECIMAL(5,2) DEFAULT 1.00,"
                . " `ajuste_atacante` DECIMAL(5,2) DEFAULT 1.00,"
                . " `bonus_polivalencia` DECIMAL(5,2) DEFAULT 1.00,"
                . " `faixa1_a` DECIMAL(8,2) DEFAULT 2.00,"
                . " `faixa1_b` DECIMAL(8,2) DEFAULT 10.00,"
                . " `faixa2_a` DECIMAL(8,2) DEFAULT 40.00,"
                . " `faixa2_b` DECIMAL(8,2) DEFAULT 100.00,"
                . " `faixa3_a` DECIMAL(8,2) DEFAULT 175.00,"
                . " `faixa3_b` DECIMAL(8,2) DEFAULT 675.00,"
                . " `faixa4_a` DECIMAL(8,2) DEFAULT 250.00,"
                . " `faixa4_b` DECIMAL(8,2) DEFAULT 4250.00,"
                . " `faixa5_a` DECIMAL(8,2) DEFAULT 350.00,"
                . " `faixa5_b` DECIMAL(8,2) DEFAULT 6850.00,"
                . " `faixa6_a` DECIMAL(8,2) DEFAULT 400.00,"
                . " `faixa6_b` DECIMAL(8,2) DEFAULT 9700.00,"
                . " `data_atualizacao` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP"
                . " ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
            $this->conn->exec($sql);

            // Garantir que a coluna percentual_salario existe caso a tabela já tenha sido criada anteriormente
            $checkCol = $this->conn->query("SHOW COLUMNS FROM `usuario_parametros_valores` LIKE 'percentual_salario'");
            if ($checkCol && $checkCol->rowCount() === 0) {
                $this->conn->exec("ALTER TABLE `usuario_parametros_valores` ADD COLUMN `percentual_salario` DECIMAL(5,3) DEFAULT 0.500 AFTER `user_id`");
            }
        } catch (\Throwable $e) {
            error_log("Erro ao criar usuario_parametros_valores: " . $e->getMessage());
        }
    }

    function getParametrosValoresPadrao(){
        return [
            'percentual_salario' => 0.50,
            'mult_idade_ate20' => 1.30,
            'mult_idade_21_22' => 1.15,
            'mult_idade_23_28' => 1.00,
            'mult_idade_29_30' => 0.90,
            'mult_idade_31_40' => 0.80,
            'mult_idade_41_mais' => 0.50,
            'bonus_falta' => 1.08,
            'fator_global' => 1.00,
            'ajuste_goleiro' => 1.00,
            'ajuste_lateral' => 1.00,
            'ajuste_zagueiro' => 1.00,
            'ajuste_ala' => 1.00,
            'ajuste_volante' => 1.00,
            'ajuste_meia' => 1.00,
            'ajuste_atacante' => 1.00,
            'bonus_polivalencia' => 1.00,
            'faixa1_a' => 2.00,
            'faixa1_b' => 10.00,
            'faixa2_a' => 40.00,
            'faixa2_b' => 100.00,
            'faixa3_a' => 175.00,
            'faixa3_b' => 675.00,
            'faixa4_a' => 250.00,
            'faixa4_b' => 4250.00,
            'faixa5_a' => 350.00,
            'faixa5_b' => 6850.00,
            'faixa6_a' => 400.00,
            'faixa6_b' => 9700.00,
        ];
    }

    function obterParametrosValores($userId){
        $this->ensureParametrosValoresTable();
        $padrao = $this->getParametrosValoresPadrao();
        try {
            $stmt = $this->conn->prepare("SELECT * FROM usuario_parametros_valores WHERE user_id = ?");
            $stmt->execute([(int)$userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                return array_merge($padrao, $row);
            }
        } catch (Exception $e) {
            error_log("Erro ao obterParametrosValores: " . $e->getMessage());
        }
        return $padrao;
    }

    function salvarParametrosValores($userId, $data){
        $this->ensureParametrosValoresTable();
        $padrao = $this->getParametrosValoresPadrao();
        $params = [];
        foreach ($padrao as $k => $v) {
            $params[$k] = isset($data[$k]) ? (float)$data[$k] : $v;
        }

        $query = "INSERT INTO usuario_parametros_valores (
            user_id, percentual_salario, mult_idade_ate20, mult_idade_21_22, mult_idade_23_28, mult_idade_29_30,
            mult_idade_31_40, mult_idade_41_mais, bonus_falta, fator_global,
            ajuste_goleiro, ajuste_lateral, ajuste_zagueiro, ajuste_ala,
            ajuste_volante, ajuste_meia, ajuste_atacante, bonus_polivalencia,
            faixa1_a, faixa1_b, faixa2_a, faixa2_b, faixa3_a, faixa3_b,
            faixa4_a, faixa4_b, faixa5_a, faixa5_b, faixa6_a, faixa6_b
        ) VALUES (
            :user_id, :percentual_salario, :mult_idade_ate20, :mult_idade_21_22, :mult_idade_23_28, :mult_idade_29_30,
            :mult_idade_31_40, :mult_idade_41_mais, :bonus_falta, :fator_global,
            :ajuste_goleiro, :ajuste_lateral, :ajuste_zagueiro, :ajuste_ala,
            :ajuste_volante, :ajuste_meia, :ajuste_atacante, :bonus_polivalencia,
            :faixa1_a, :faixa1_b, :faixa2_a, :faixa2_b, :faixa3_a, :faixa3_b,
            :faixa4_a, :faixa4_b, :faixa5_a, :faixa5_b, :faixa6_a, :faixa6_b
        ) ON DUPLICATE KEY UPDATE
            percentual_salario = VALUES(percentual_salario),
            mult_idade_ate20 = VALUES(mult_idade_ate20),
            mult_idade_21_22 = VALUES(mult_idade_21_22),
            mult_idade_23_28 = VALUES(mult_idade_23_28),
            mult_idade_29_30 = VALUES(mult_idade_29_30),
            mult_idade_31_40 = VALUES(mult_idade_31_40),
            mult_idade_41_mais = VALUES(mult_idade_41_mais),
            bonus_falta = VALUES(bonus_falta),
            fator_global = VALUES(fator_global),
            ajuste_goleiro = VALUES(ajuste_goleiro),
            ajuste_lateral = VALUES(ajuste_lateral),
            ajuste_zagueiro = VALUES(ajuste_zagueiro),
            ajuste_ala = VALUES(ajuste_ala),
            ajuste_volante = VALUES(ajuste_volante),
            ajuste_meia = VALUES(ajuste_meia),
            ajuste_atacante = VALUES(ajuste_atacante),
            bonus_polivalencia = VALUES(bonus_polivalencia),
            faixa1_a = VALUES(faixa1_a),
            faixa1_b = VALUES(faixa1_b),
            faixa2_a = VALUES(faixa2_a),
            faixa2_b = VALUES(faixa2_b),
            faixa3_a = VALUES(faixa3_a),
            faixa3_b = VALUES(faixa3_b),
            faixa4_a = VALUES(faixa4_a),
            faixa4_b = VALUES(faixa4_b),
            faixa5_a = VALUES(faixa5_a),
            faixa5_b = VALUES(faixa5_b),
            faixa6_a = VALUES(faixa6_a),
            faixa6_b = VALUES(faixa6_b)";

        $stmt = $this->conn->prepare($query);
        $params['user_id'] = (int)$userId;
        return $stmt->execute($params);
    }

    function restaurarParametrosValoresPadrao($userId){
        $this->ensureParametrosValoresTable();
        $stmt = $this->conn->prepare("DELETE FROM usuario_parametros_valores WHERE user_id = ?");
        return $stmt->execute([(int)$userId]);
    }

    function calcularPasse($novaId = null, $nivel = null, $nascimento = null, $cobrancaFalta = null, $stringPosicoes = null, $customParams = null){
        if($novaId == null){

            $nivel = (int)$this->nivel;

            if ($this->nascimento < 100) {
                $idade = (int)$this->nascimento;
            } else {
                $anoAtual = date("Y");
                $idade = $anoAtual - (int)$this->nascimento;
            }

            $cobrancaFalta = $this->cobradorFalta;
            $stringPosicoes = $this->stringPosicoes;

        } else {
            $result = $this->readOne($novaId);
			if($nivel == null){
				$nivel = $result['nivel'];
			} else {
				$nivel = $nivel;
			}
			if($nascimento == null){
				$idade = $result['idade'];
			} else {
				$anoAtual = date("Y");
                $idade = $anoAtual - (int)$nascimento;
			}
            if($cobrancaFalta == null){
				$cobrancaFalta = $result['cobradorFalta'];
			} else {
				$cobrancaFalta = $cobrancaFalta;
			}
            if($stringPosicoes == null){
				$stringPosicoes = $result['stringPosicoes'];
			} else {
				$stringPosicoes = $stringPosicoes;
			}
        }

        // Se não foi passado customParams explicitamente, verificar se há usuário logado com preferências salvas
        if ($customParams === null && isset($_SESSION['user_id']) && !empty($_SESSION['user_id'])) {
            $customParams = $this->obterParametrosValores($_SESSION['user_id']);
        }

        // Clean and parse stringPosicoes if it's not in standard binary format (e.g. MEC, ME, MD, MC)
        if ($stringPosicoes !== null && !preg_match('/^[01]+$/', $stringPosicoes)) {
            $parts = preg_split('/[^A-Z0-9]/i', strtoupper($stringPosicoes));
            $binary = str_repeat('0', 15);
            $siglaToIdx = [
                'G' => 0, 'LD' => 1, 'LE' => 2, 'Z' => 3, 'AD' => 4, 'AE' => 5,
                'V' => 6, 'MD' => 7, 'ME' => 8, 'MC' => 9, 'MA' => 10, 'MEC' => 11,
                'PD' => 12, 'PE' => 13, 'CA' => 14
            ];
            foreach ($parts as $part) {
                $part = trim($part);
                if (isset($siglaToIdx[$part])) {
                    $binary[$siglaToIdx[$part]] = '1';
                }
            }
            $stringPosicoes = $binary;
        }

        if ($customParams !== null && is_array($customParams)) {
            $ajGoleiro = (float)($customParams['ajuste_goleiro'] ?? 1.0);
            $ajLateral = (float)($customParams['ajuste_lateral'] ?? 1.0);
            $ajZagueiro = (float)($customParams['ajuste_zagueiro'] ?? 1.0);
            $ajAla = (float)($customParams['ajuste_ala'] ?? 1.0);
            $ajVolante = (float)($customParams['ajuste_volante'] ?? 1.0);
            $ajMeia = (float)($customParams['ajuste_meia'] ?? 1.0);
            $ajAtacante = (float)($customParams['ajuste_atacante'] ?? 1.0);

            // 15 posições: G, LD, LE, Z, AD, AE, V, MD, ME, MC, MA, MEC, PD, PE, CA
            $ajustePorPosicao = array(
                $ajGoleiro,   // 0: G
                $ajLateral,   // 1: LD
                $ajLateral,   // 2: LE
                $ajZagueiro,  // 3: Z
                $ajAla,       // 4: AD
                $ajAla,       // 5: AE
                $ajVolante,   // 6: V
                $ajMeia,      // 7: MD
                $ajMeia,      // 8: ME
                $ajMeia,      // 9: MC
                $ajMeia,      // 10: MA
                $ajMeia,      // 11: MEC
                $ajAtacante,  // 12: PD
                $ajAtacante,  // 13: PE
                $ajAtacante   // 14: CA
            );

            $polivFactor = (float)($customParams['bonus_polivalencia'] ?? 1.0);
            $bonusPolivalencia = array(
                1 => 1.0,
                2 => 1.0 * $polivFactor,
                3 => 1.0 * ($polivFactor ** 1.2),
                4 => 1.0 * ($polivFactor ** 1.4),
                5 => 1.0 * ($polivFactor ** 1.6),
                6 => 1.0 * ($polivFactor ** 1.8),
                7 => 1.0 * ($polivFactor ** 2.0)
            );

            $bonusCobrancaFalta = (float)($customParams['bonus_falta'] ?? 1.08);
            $fatorGlobal = (float)($customParams['fator_global'] ?? 1.0);

            $idadeMax = array(1=>20, 2=>22, 3=>28, 4=>30, 5=>40, 6=>45);
            $idadeMult = array(
                1 => (float)($customParams['mult_idade_ate20'] ?? 1.3),
                2 => (float)($customParams['mult_idade_21_22'] ?? 1.15),
                3 => (float)($customParams['mult_idade_23_28'] ?? 1.0),
                4 => (float)($customParams['mult_idade_29_30'] ?? 0.9),
                5 => (float)($customParams['mult_idade_31_40'] ?? 0.8),
                6 => (float)($customParams['mult_idade_41_mais'] ?? 0.5)
            );

            $parametroA = array(
                0 => (float)($customParams['faixa1_a'] ?? 2),
                1 => (float)($customParams['faixa2_a'] ?? 40),
                2 => (float)($customParams['faixa3_a'] ?? 175),
                3 => (float)($customParams['faixa4_a'] ?? 250),
                4 => (float)($customParams['faixa5_a'] ?? 350),
                5 => (float)($customParams['faixa6_a'] ?? 400)
            );
            $parametroB = array(
                0 => (float)($customParams['faixa1_b'] ?? 10),
                1 => (float)($customParams['faixa2_b'] ?? 100),
                2 => (float)($customParams['faixa3_b'] ?? 675),
                3 => (float)($customParams['faixa4_b'] ?? 4250),
                4 => (float)($customParams['faixa5_b'] ?? 6850),
                5 => (float)($customParams['faixa6_b'] ?? 9700)
            );
        } else {
            $ajustePorPosicao = array(1,1,1,1,1,1,1,1,1,1,1,1,1,1,1);
            $bonusPolivalencia = array(1=>1,2=>1,3=>1,4=>1,5=>1,6=>1,7=>1);
            $bonusCobrancaFalta = 1.08;
            $fatorGlobal = 1.0;
            $idadeMax = array(1=>20,2=>22,3=>28,4=>30,5=>40,6=>45);
            $idadeMult = array(1=>1.3,2=>1.15,3=>1,4=>0.9,5=>0.8,6=>0.5);
            $parametroA = array(0=>2, 1=>40,2=>175,3=>250,4=>350,5=>400);
            $parametroB = array(0=>10, 1=>100,2=>675,3=>4250,4=>6850,5=>9700);
        }

        $nivelMin = array(0=>10,1=>31,2=>51,3=>71,4=>81,5=>89);
        $nivelMax = array(0=>30,1=>50,2=>70,3=>80,4=>88,5=>97);

        //determinacao da faixa de nivel
        $faixaNivel = 0;
        for($i = 0;$i < 6; $i++){
            if($nivel<=$nivelMax[$i]){
                $faixaNivel = $i;
                break;
            }
            $faixaNivel = $i;
        }

        //determinacao da faixa de idade
        $faixaIdade = 1;
        for($i = 1;$i < 7; $i++){
            if($idade<=$idadeMax[$i]){
                $faixaIdade = $i;
                break;
            }
            $faixaIdade = $i;
        }

        //calculo base
        $base = ($parametroA[$faixaNivel] * ($nivel - $nivelMin[$faixaNivel])) + $parametroB[$faixaNivel];

        $passe = $base;

        //cobranca falta
        if($cobrancaFalta > 0){
            $passe = $passe * $bonusCobrancaFalta;
        }

        //idade
        $passe = $passe * $idadeMult[$faixaIdade];

        //posicoes
        $posicoes = str_split($stringPosicoes, 1);
        $polivalencia = array_sum($posicoes);
        if ($polivalencia <= 0) {
            $polivalencia = 1;
        }
        if($polivalencia > 7){
          $polivalencia = 7;
        }
        foreach($posicoes as $key=>&$posicao_especifica){
            $posicao_especifica = (int)$posicao_especifica * ($ajustePorPosicao[$key] ?? 1);
        }

        unset($posicao_especifica);

        $passe = 1000 * $passe * ((array_sum($posicoes))/($polivalencia)) * $bonusPolivalencia[$polivalencia] * $fatorGlobal;

        if($passe < 0){
            $passe = 0;
        }

        return $passe;

    }

    function recalcularPassesEmMassa($userId){
        $userId = (int)$userId;
        $params = $this->obterParametrosValores($userId);
        $percentualSalario = (float)($params['percentual_salario'] ?? 0.50);

        $query = "
            SELECT 
                j.id, j.Nivel, j.Nascimento, j.CobradorFalta, j.StringPosicoes
            FROM contratos_jogador cj
            INNER JOIN clube c ON cj.clube = c.id
            INNER JOIN paises p ON c.Pais = p.id
            INNER JOIN jogador j ON cj.jogador = j.id
            WHERE p.dono = ? AND cj.tipoContrato = 0
        ";

        $stmt = $this->conn->prepare($query);
        $stmt->execute([$userId]);
        $jogadores = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $stmtUpdateJogador = $this->conn->prepare("UPDATE jogador SET valor = ? WHERE id = ?");
        $stmtUpdateContrato = $this->conn->prepare("UPDATE contratos_jogador SET salario = ? WHERE jogador = ? AND tipoContrato = 0");

        $totalAtualizados = 0;
        $this->conn->beginTransaction();
        try {
            foreach ($jogadores as $row) {
                $jId = (int)$row['id'];
                $nivel = (int)$row['Nivel'];
                $nasc = $row['Nascimento'];
                $cobradorFalta = (int)$row['CobradorFalta'];
                $stringPosicoes = $row['StringPosicoes'];

                $novoValor = $this->calcularPasse($jId, $nivel, $nasc, $cobradorFalta, $stringPosicoes, $params);
                $novoSalario = $this->calcularSalario($novoValor, $percentualSalario);

                $stmtUpdateJogador->execute([$novoValor, $jId]);
                $stmtUpdateContrato->execute([$novoSalario, $jId]);
                $totalAtualizados++;
            }
            $this->conn->commit();
            return [
                'success' => true,
                'total' => $totalAtualizados
            ];
        } catch (Exception $e) {
            $this->conn->rollBack();
            error_log("Erro em recalcularPassesEmMassa: " . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'total' => 0
            ];
        }
    }

    function recalcularPasseIndividual($idJogador, $userId = null){
        $idJogador = (int)$idJogador;
        if ($idJogador <= 0) {
            return ['success' => false, 'error' => 'ID de jogador inválido.'];
        }

        // Se não foi passado $userId, tenta pegar do dono do clube/país do jogador ou da sessão
        if ($userId === null || (int)$userId <= 0) {
            if (isset($_SESSION['user_id']) && !empty($_SESSION['user_id'])) {
                $userId = (int)$_SESSION['user_id'];
            } else {
                $stmtOwner = $this->conn->prepare("
                    SELECT p.dono
                    FROM contratos_jogador cj
                    INNER JOIN clube c ON cj.clube = c.id
                    INNER JOIN paises p ON c.Pais = p.id
                    WHERE cj.jogador = ? AND cj.tipoContrato = 0
                    LIMIT 1
                ");
                $stmtOwner->execute([$idJogador]);
                $donoEncontrado = $stmtOwner->fetchColumn();
                $userId = $donoEncontrado ? (int)$donoEncontrado : 0;
            }
        }

        $params = $this->obterParametrosValores($userId);
        $percentualSalario = (float)($params['percentual_salario'] ?? 0.50);

        $stmtJog = $this->conn->prepare("SELECT id, Nivel, Nascimento, CobradorFalta, StringPosicoes FROM jogador WHERE id = ? LIMIT 1");
        $stmtJog->execute([$idJogador]);
        $row = $stmtJog->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return ['success' => false, 'error' => 'Jogador não encontrado.'];
        }

        $nivel = (int)$row['Nivel'];
        $nasc = $row['Nascimento'];
        $cobradorFalta = (int)$row['CobradorFalta'];
        $stringPosicoes = $row['StringPosicoes'];

        $novoValor = $this->calcularPasse($idJogador, $nivel, $nasc, $cobradorFalta, $stringPosicoes, $params);
        $novoSalario = $this->calcularSalario($novoValor, $percentualSalario);

        $this->conn->beginTransaction();
        try {
            $stmtUpdateJogador = $this->conn->prepare("UPDATE jogador SET valor = ? WHERE id = ?");
            $stmtUpdateJogador->execute([$novoValor, $idJogador]);

            $stmtUpdateContrato = $this->conn->prepare("UPDATE contratos_jogador SET salario = ? WHERE jogador = ? AND tipoContrato = 0");
            $stmtUpdateContrato->execute([$novoSalario, $idJogador]);

            $this->conn->commit();

            return [
                'success' => true,
                'idJogador' => $idJogador,
                'valor' => $novoValor,
                'salario' => $novoSalario
            ];
        } catch (Exception $e) {
            $this->conn->rollBack();
            error_log("Erro em recalcularPasseIndividual: " . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    function selecionarElencoTime($id_time,$from_record_num,$records_per_page){

        $id_time = htmlspecialchars(strip_tags($id_time));

        $query = "SELECT j.id as idJogador, j.cobradorFalta, j.Sexo as sexoJogador, j.Nome as nomeJogador, j.Nascimento, c.titularidade, c.posicaoBase, c.capitao, c.cobrancaPenalti, c.ModificadorNivel, c.encerramento, c.tipoContrato, j.valor, j.disponibilidade, p.bandeira as bandeiraPais, p.sigla as siglaPais, j.Nivel, j.StringPosicoes, p.id as idPais, c.titularidade, m.Nome as mentalidade, p.dono as donoJogador, FLOOR((DATEDIFF(CURDATE(), j.Nascimento))/365) as Idade, j.foto, c.numeroCamisa, c.clubeVinculado 
        FROM contratos_jogador c
        LEFT JOIN jogador j ON c.jogador = j.id
        LEFT JOIN mentalidade m ON j.Mentalidade = m.ID
        LEFT JOIN paises p ON j.Pais = p.id
        WHERE c.clube = ?
        ORDER BY c.titularidade DESC, j.StringPosicoes DESC
                LIMIT
                    {$from_record_num}, {$records_per_page}";

        $stmt = $this->conn->prepare( $query );
        $stmt->bindParam(1,$id_time);
        $stmt->execute();

        return $stmt;
        }

        public function countAllSingleTeam($timeId){

            $timeId = htmlspecialchars(strip_tags((string)($timeId ?? '')));

        $query = "SELECT jogador FROM contratos_jogador WHERE clube = ? ";

        $stmt = $this->conn->prepare( $query );
        $stmt->bindParam(1,$timeId);
        $stmt->execute();

        $num = $stmt->rowCount();

        return $num;
        }

        function ultimaTransferencia($id_jogador, $id_time){

            $id_jogador = htmlspecialchars(strip_tags((string)($id_jogador ?? '')));
            $id_time = htmlspecialchars(strip_tags((string)($id_time ?? '')));


        $query = "SELECT c.Nome, t.data, c.ID FROM transferencias t
        LEFT JOIN clube c ON t.clubeOrigem = c.ID
        WHERE t.jogador=:jogador AND t.clubeDestino=:clubeDestino ORDER BY t.data DESC LIMIT 0,1";

        $stmt = $this->conn->prepare( $query );
        $stmt->bindParam(":clubeDestino",$id_time);
        $stmt->bindParam(":jogador",$id_jogador);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if($row) {
            $row['data'] = !empty($row['data']) ? date("d-m-Y", strtotime($row['data'])) : 'indet.';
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

        function listaPosicoes($stringPosicoes){
            if (empty($stringPosicoes)) {
                return '';
            }
            $html = (string)$stringPosicoes;
            $needle = "1";
            $lastPos = 0;
            $positions = array();

            while (($lastPos = strpos($html, $needle, $lastPos))!== false) {
                $positions[] = $lastPos;
                $lastPos = $lastPos + strlen($needle);
            }

            $posicoes = '';
            foreach ($positions as $value) {
                $busca = $value+1;
                $query = "SELECT Sigla FROM posicoes WHERE ID=?";
                $newstmt = $this->conn->prepare( $query );
                $newstmt->bindParam(1, $busca);
                $newstmt->execute();
                $info = $newstmt->fetch(PDO::FETCH_ASSOC);
                extract($info);
                $posicoes .= $Sigla;
                $posicoes .= "-";
            }

            $posicoes = substr($posicoes, 0, -1);

            return $posicoes;
        }

        function posicaoPorSigla($siglaPosicao){
                $query = "SELECT ID FROM posicoes WHERE Sigla=? LIMIT 0,1";
                $newstmt = $this->conn->prepare( $query );
                $newstmt->bindParam(1, $siglaPosicao);
                $newstmt->execute();
                $info = $newstmt->fetch(PDO::FETCH_ASSOC);

                return isset($info['ID']) ? $info['ID'] : 0;
        }

        function posicaoPorCodigo($codigoPosicao){
            $query = "SELECT Sigla FROM posicoes WHERE ID=? LIMIT 0,1";
            $newstmt = $this->conn->prepare( $query );
            $newstmt->bindParam(1, $codigoPosicao);
            $newstmt->execute();
            $info = $newstmt->fetch(PDO::FETCH_ASSOC);

            return isset($info['Sigla']) ? $info['Sigla'] : '';
        }

        function nomePosicaoPorCodigo($codigoPosicao){
            $query = "SELECT Nome FROM posicoes WHERE ID=? LIMIT 0,1";
            $newstmt = $this->conn->prepare( $query );
            $newstmt->bindParam(1, $codigoPosicao);
            $newstmt->execute();
            $info = $newstmt->fetch(PDO::FETCH_ASSOC);

            return isset($info['Nome']) ? $info['Nome'] : '';
        }

        function lerPropostasPendentes($idUsuario,$admin, $from_record_num,$records_per_page){
            $idUsuario = htmlspecialchars(strip_tags($idUsuario));
			
			if($admin == 0){
				$admin_query = "";
			} else {
				$admin_query = " 
				UNION 
				SELECT j.Nome as nomeJogador, c.id as idClubeOrigem, d.id as idClubeDestino, c.Nome as clubeOrigem, d.Nome as clubeDestino, t.valor, c.Escudo as escudoOrigem, d.Escudo as escudoDestino, j.id as idJogador, 'inbox' as direcao, t.data as data, t.dataConclusao as dataConclusao, j.Nivel as nivelJogador, t.status_execucao as status_execucao, t.id as idTransferencia, (case when t.status_execucao = 0 then 1 else 2 end) as precedencia, emprestimo, encerramento, t.mensagens 
				FROM transferencias t
				LEFT JOIN clube c ON t.clubeOrigem = c.id
				LEFT JOIN jogador j ON t.jogador = j.id
				LEFT JOIN paises p ON c.Pais = p.id
				LEFT JOIN clube d ON t.clubeDestino = d.id
				LEFT JOIN paises q ON j.Pais = q.id
				LEFT JOIN paises z ON d.Pais = z.id
				WHERE (p.dono = 0 AND q.dono = 0 AND (t.status_execucao = 0 OR t.status_execucao = 3))";
			
			}

            $query = "SELECT j.Nome as nomeJogador, c.id as idClubeOrigem, d.id as idClubeDestino, c.Nome as clubeOrigem, d.Nome as clubeDestino, t.valor, c.Escudo as escudoOrigem, d.Escudo as escudoDestino, j.id as idJogador, 'inbox' as direcao, t.data as data, t.dataConclusao as dataConclusao, j.Nivel as nivelJogador, t.status_execucao as status_execucao, t.id as idTransferencia, (case when t.status_execucao = 0 then 1 else 2 end) as precedencia, emprestimo, encerramento, t.mensagens 
            FROM transferencias t
            LEFT JOIN clube c ON t.clubeOrigem = c.id
            LEFT JOIN jogador j ON t.jogador = j.id
            LEFT JOIN paises p ON c.Pais = p.id
            LEFT JOIN clube d ON t.clubeDestino = d.id
            LEFT JOIN paises q ON j.Pais = q.id
            LEFT JOIN paises z ON d.Pais = z.id
            WHERE ((p.dono = ? AND (t.status_execucao = 0 OR t.status_execucao = 3)) OR (c.id = 0 AND z.dono <> ? AND q.dono = ? AND (t.status_execucao = 0 OR t.status_execucao = 3)))
            UNION
            SELECT j.Nome as nomeJogador, c.id as idClubeOrigem, d.id as idClubeDestino, c.Nome as clubeOrigem,  d.Nome as clubeDestino, t.valor, c.Escudo as escudoOrigem, d.Escudo as escudoDestino, j.id as idJogador, 'outbox' as direcao, t.data as data, t.dataConclusao as dataConclusao, j.Nivel as nivelJogador, t.status_execucao, t.id as idTransferencia, (case when t.status_execucao = 0 OR t.status_execucao = 2 then 1 else 2 end) as precedencia, emprestimo, encerramento, t.mensagens 
            FROM transferencias t
            LEFT JOIN clube d ON t.clubeDestino = d.id
            LEFT JOIN jogador j ON t.jogador = j.id
            LEFT JOIN paises p ON d.Pais = p.id
            LEFT JOIN clube c ON t.clubeOrigem = c.id
            LEFT JOIN paises q ON j.Pais = q.id
            WHERE p.dono = ? AND (c.id <> 0 OR q.dono <> ?) AND (t.status_execucao != 1 OR (t.clubeOrigem != 0 AND t.clubeDestino != 0)) ".$admin_query ." 
            ORDER BY precedencia ASC, data DESC
                    LIMIT
                        {$from_record_num}, {$records_per_page}";

            $stmt = $this->conn->prepare( $query );
            $stmt->bindParam(1,$idUsuario);
            $stmt->bindParam(2,$idUsuario);
            $stmt->bindParam(3,$idUsuario);
            $stmt->bindParam(4,$idUsuario);
            $stmt->bindParam(5,$idUsuario);
            $stmt->execute();

            return $stmt;

        }

        public function contarPropostasPendentes($idUsuario, $admin) {
            $idUsuario = htmlspecialchars(strip_tags($idUsuario));
            
            if($admin == 0){
                $admin_query = "";
            } else {
                $admin_query = " 
                UNION 
                SELECT t.id 
                FROM transferencias t
                LEFT JOIN clube c ON t.clubeOrigem = c.id
                LEFT JOIN jogador j ON t.jogador = j.id
                LEFT JOIN paises p ON c.Pais = p.id
                LEFT JOIN clube d ON t.clubeDestino = d.id
                LEFT JOIN paises q ON j.Pais = q.id
                LEFT JOIN paises z ON d.Pais = z.id
                WHERE (p.dono = 0 AND q.dono = 0 AND (t.status_execucao = 0 OR t.status_execucao = 3))";
            }

            $query = "SELECT t.id 
            FROM transferencias t
            LEFT JOIN clube c ON t.clubeOrigem = c.id
            LEFT JOIN jogador j ON t.jogador = j.id
            LEFT JOIN paises p ON c.Pais = p.id
            LEFT JOIN clube d ON t.clubeDestino = d.id
            LEFT JOIN paises q ON j.Pais = q.id
            LEFT JOIN paises z ON d.Pais = z.id
            WHERE ((p.dono = ? AND (t.status_execucao = 0 OR t.status_execucao = 3)) OR (c.id = 0 AND z.dono <> ? AND q.dono = ? AND (t.status_execucao = 0 OR t.status_execucao = 3)))
            UNION
            SELECT t.id 
            FROM transferencias t
            LEFT JOIN clube d ON t.clubeDestino = d.id
            LEFT JOIN jogador j ON t.jogador = j.id
            LEFT JOIN paises p ON d.Pais = p.id
            LEFT JOIN clube c ON t.clubeOrigem = c.id
            LEFT JOIN paises q ON j.Pais = q.id
            WHERE p.dono = ? AND (c.id <> 0 OR q.dono <> ?) AND (t.status_execucao != 1 OR (t.clubeOrigem != 0 AND t.clubeDestino != 0)) ".$admin_query;

            $stmt = $this->conn->prepare( $query );
            $stmt->bindParam(1,$idUsuario);
            $stmt->bindParam(2,$idUsuario);
            $stmt->bindParam(3,$idUsuario);
            $stmt->bindParam(4,$idUsuario);
            $stmt->bindParam(5,$idUsuario);
            $stmt->execute();
            return $stmt->rowCount();
        }

        public function contarPropostasAcaoPendente($idUsuario) {
            $idUsuario = htmlspecialchars(strip_tags($idUsuario));
            $query = "
                SELECT t.id 
                FROM transferencias t
                LEFT JOIN clube c ON t.clubeOrigem = c.id
                LEFT JOIN jogador j ON t.jogador = j.id
                LEFT JOIN paises p ON c.Pais = p.id
                LEFT JOIN clube d ON t.clubeDestino = d.id
                LEFT JOIN paises q ON j.Pais = q.id
                LEFT JOIN paises z ON d.Pais = z.id
                WHERE ((p.dono = ? AND t.status_execucao = 0) OR (c.id = 0 AND z.dono <> ? AND q.dono = ? AND t.status_execucao = 0))
                UNION
                SELECT t.id 
                FROM transferencias t
                LEFT JOIN clube d ON t.clubeDestino = d.id
                LEFT JOIN jogador j ON t.jogador = j.id
                LEFT JOIN paises p ON d.Pais = p.id
                LEFT JOIN clube c ON t.clubeOrigem = c.id
                LEFT JOIN paises q ON j.Pais = q.id
                WHERE p.dono = ? AND (c.id <> 0 OR q.dono <> ?) AND t.status_execucao = 2";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(1, $idUsuario);
            $stmt->bindParam(2, $idUsuario);
            $stmt->bindParam(3, $idUsuario);
            $stmt->bindParam(4, $idUsuario);
            $stmt->bindParam(5, $idUsuario);
            $stmt->execute();
            return $stmt->rowCount();
        }

        public function contarPropostas($idUsuario, $somenteRecebidas = null){

            $idUsuario = htmlspecialchars(strip_tags($idUsuario));

            if($somenteRecebidas == null){
            $subQuery = "UNION
            SELECT t.id FROM transferencias t
            LEFT JOIN clube d ON t.clubeDestino = d.id
            LEFT JOIN paises p ON d.Pais = p.id
            WHERE p.dono = ? ";
            } else {
                $subQuery = "";
            }

        $query = "SELECT t.id FROM transferencias t
        LEFT JOIN jogador j ON t.jogador = j.id
        LEFT JOIN paises p ON j.Pais = p.id
        LEFT JOIN clube c ON t.clubeOrigem = c.id
        LEFT JOIN paises q ON c.Pais = q.id
        WHERE ((p.dono = ? AND t.clubeOrigem = 0) OR (t.clubeOrigem <> 0 AND q.dono = ?)) AND (t.status_execucao = 0 OR t.status_execucao = 2) ".$subQuery;

        $stmt = $this->conn->prepare( $query );
        $stmt->bindParam(1,$idUsuario);
        $stmt->bindParam(2,$idUsuario);
        if($somenteRecebidas == null){
            $stmt->bindParam(3,$idUsuario);
        }
        $stmt->execute();

        $num = $stmt->rowCount();

        return $num;
        }

        public function avaliarProposta($idTransferencia, $acao, $valor = null, $mensagem = null, $remetenteNome = null){

            $idTransferencia = htmlspecialchars(strip_tags($idTransferencia));
            $acao = htmlspecialchars(strip_tags($acao));

            // Carrega mensagens atuais para anexar se houver nova mensagem
            $queryMsg = "SELECT mensagens FROM transferencias WHERE id = ?";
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
                    'valor' => ($acao === 'contrapropor') ? $valor : null,
                    'texto' => trim(htmlspecialchars(strip_tags($mensagem))),
                    'data' => date('Y-m-d H:i:s')
                ];
            }
            $mensagensJson = !empty($historico) ? json_encode($historico, JSON_UNESCAPED_UNICODE) : null;

            if($acao == 'recusar'){
                $query = "UPDATE transferencias SET status_execucao = 3, dataConclusao = NOW(), mensagens = :mensagens WHERE id = :id";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(':mensagens', $mensagensJson);
                $stmt->bindParam(':id', $idTransferencia);

            }

            if($acao == 'contrapropor'){
                $query = "UPDATE transferencias SET status_execucao = 2, valor = :valor, dataConclusao = NOW(), mensagens = :mensagens WHERE id = :id";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(':valor', $valor);
                $stmt->bindParam(':mensagens', $mensagensJson);
                $stmt->bindParam(':id', $idTransferencia);

            }

            if($acao == 'aceitar'){

                $infoquery = "SELECT jogador, clubeOrigem, clubeDestino, valor, encerramento, emprestimo FROM transferencias WHERE id = ?";
                $stmt = $this->conn->prepare($infoquery);
                $stmt->bindParam(1,$idTransferencia);
                if($stmt->execute()){
                } else {
                    return false;
                }
                $row = $stmt->fetch(PDO::FETCH_ASSOC);

                if($row['valor'] == 0){
                    $passe = $this->calcularPasse($row['jogador']);
                } else {
                    $passe = $row['valor'];
                }


                $novoSalario = $this->calcularSalario($passe);
                
                if($row['emprestimo'] == 1 || $row['emprestimo'] == 2){
                    $clubeVinculado = $row['clubeOrigem'];
                } else {
                    $clubeVinculado = 0;
                }
                
                // Verificar se o jogador tem um contrato ativo real (clube > 0)
                $query_check_contrato = "SELECT clube FROM contratos_jogador WHERE jogador = ? AND tipoContrato = 0";
                $stmt_check = $this->conn->prepare($query_check_contrato);
                $stmt_check->bindParam(1, $row['jogador']);
                $stmt_check->execute();
                $contratoAtivo = $stmt_check->fetch(PDO::FETCH_ASSOC);
                $clubeAnterior = $contratoAtivo ? (int)$contratoAtivo['clube'] : 0;

                if(!$contratoAtivo || $contratoAtivo['clube'] == 0){
                    $prequery = "INSERT INTO contratos_jogador SET
                    clube=:clube, tipoContrato=0, clubeVinculado=:clubeVinculado, salario=:salario, capitao=0, cobrancaPenalti=0, titularidade=-1, jogador=:jogador, encerramento=:encerramento";
                    $stmt = $this->conn->prepare($prequery);
                } else {
                    $prequery = "UPDATE contratos_jogador
                    SET
                        clube=:clube, encerramento=:encerramento, clubeVinculado=:clubeVinculado, tipoContrato=0, salario=:salario, capitao=0, cobrancaPenalti=0, titularidade=-1
                        WHERE jogador=:jogador AND tipoContrato=0";
                    $stmt = $this->conn->prepare($prequery);
                }
                $stmt->bindParam(':clube',$row['clubeDestino']);
                $stmt->bindParam(':salario',$novoSalario);
                $stmt->bindParam(':jogador',$row['jogador']);
                $stmt->bindParam(':encerramento', $row['encerramento']);
                $stmt->bindParam(':clubeVinculado', $clubeVinculado);

                if($stmt->execute()){
                    if ($clubeAnterior !== (int)$row['clubeDestino']) {
                        $this->limparSuspensoesClube($row['jogador']);
                    }
                } else {
                    return false;
                }


                $otherquery = "UPDATE jogador SET valor=:valor, disponibilidade = CASE WHEN disponibilidade = 1 THEN 0 ELSE disponibilidade END WHERE id=:jogador";
                $stmt = $this->conn->prepare($otherquery);
                $stmt->bindParam(':valor',$passe);
                $stmt->bindParam(':jogador',$row['jogador']);
                if($stmt->execute()){
                } else {
                    return false;
                }

                $newquery = "UPDATE transferencias SET status_execucao = 3, dataConclusao = NOW() WHERE id <> ? AND jogador = ? AND status_execucao <> 1";
                $stmt = $this->conn->prepare($newquery);
                $stmt->bindParam(1,$idTransferencia);
                $stmt->bindParam(2,$row['jogador']);
                //$stmt->bindParam(3,$row['clubeDestino']);
                $stmt->execute();

                $query = "UPDATE transferencias SET status_execucao = 1, dataConclusao = NOW() WHERE id = ?";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(1,$idTransferencia);


            }

            if($stmt->execute()){
                if ($acao == 'aceitar') {
                    try {
                        require_once __DIR__ . '/transfer.php';
                        $transObj = new Transfer($this->conn);
                        if ($transObj->carregarPorId((int)$idTransferencia)) {
                            $transObj->notificarDiscord();
                        }
                    } catch (\Throwable $e) {
                        error_log("[Discord Webhook] Erro ao notificar no avaliarProposta: " . $e->getMessage());
                    }
                }
                return true;
            } else {
                return false;
            }
        }


        function exportacao($idPais = null, $idTime = null, $orderBy = null, $idLiga = null){

            $idPais = $idPais !== null ? htmlspecialchars(strip_tags((string)$idPais)) : null;
            $idTime = $idTime !== null ? htmlspecialchars(strip_tags((string)$idTime)) : null;
			$idLiga = $idLiga !== null ? htmlspecialchars(strip_tags((string)$idLiga)) : null;

            $orderClause = "";
            if($orderBy != null){
                $orderClause = " ORDER BY c.titularidade DESC, c.posicaoBase ASC ";
            }

            if($idTime != null){
                $query = "SELECT DISTINCT a.ID as idJogador, a.Nome as nomeJogador, FLOOR((DATEDIFF(CURDATE(), a.Nascimento))/365) as Idade, o.Sigla as posicao, c.titularidade, c.posicaoBase as codigoPosicaoBase, a.Mentalidade, a.CobradorFalta, a.StringPosicoes, (a.Nivel + c.ModificadorNivel) as Nivel, a.Marcacao, a.Desarme, a.VisaoJogo, a.Movimentacao, a.Cruzamentos, a.Cabeceamento, a.Tecnica, a.ControleBola, a.Finalizacao, a.FaroGol, a.Velocidade, a.Forca, a.Reflexos, a.Seguranca, a.Saidas, a.JogoAereo, a.Lancamentos, a.DefesaPenaltis, a.Determinacao, a.DeterminacaoOriginal, p.bandeira as Nacionalidade, (a.Marcacao + a.Desarme + a.VisaoJogo + a.Movimentacao + a.Cruzamentos + a.Cabeceamento + a.Tecnica + a.ControleBola + a.Finalizacao + a.FaroGol + a.Velocidade + a.Forca + a.Reflexos + a.Seguranca + a.Saidas + a.JogoAereo + a.Lancamentos + a.DefesaPenaltis + a.Determinacao) as somaAtributos, a.Nascimento, b.Nome as Time, b.ID as idTime, CASE WHEN a.sexo = 1 THEN 'F' WHEN a.sexo = 0 THEN 'M' END as sexo, a.externalID
                FROM contratos_jogador c
                INNER JOIN jogador a ON a.ID = c.jogador
                INNER JOIN clube b ON b.ID = c.clube
                LEFT JOIN paises p ON a.Pais = p.id
                LEFT JOIN posicoes o ON c.posicaoBase = o.ID 
                WHERE c.clube = :clube" . $orderClause;
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(":clube", $idTime);
                $stmt->execute();
                return $stmt;
            } else if($idPais != null){
                $query = "SELECT DISTINCT a.ID as idJogador, a.Nome as nomeJogador, FLOOR((DATEDIFF(CURDATE(), a.Nascimento))/365) as Idade, o.Sigla as posicao, c.titularidade, c.posicaoBase as codigoPosicaoBase, a.Mentalidade, a.CobradorFalta, a.StringPosicoes, (a.Nivel + c.ModificadorNivel) as Nivel, a.Marcacao, a.Desarme, a.VisaoJogo, a.Movimentacao, a.Cruzamentos, a.Cabeceamento, a.Tecnica, a.ControleBola, a.Finalizacao, a.FaroGol, a.Velocidade, a.Forca, a.Reflexos, a.Seguranca, a.Saidas, a.JogoAereo, a.Lancamentos, a.DefesaPenaltis, a.Determinacao, a.DeterminacaoOriginal, p.bandeira as Nacionalidade, (a.Marcacao + a.Desarme + a.VisaoJogo + a.Movimentacao + a.Cruzamentos + a.Cabeceamento + a.Tecnica + a.ControleBola + a.Finalizacao + a.FaroGol + a.Velocidade + a.Forca + a.Reflexos + a.Seguranca + a.Saidas + a.JogoAereo + a.Lancamentos + a.DefesaPenaltis + a.Determinacao) as somaAtributos, a.Nascimento, b.Nome as Time, b.ID as idTime, CASE WHEN a.sexo = 1 THEN 'F' WHEN a.sexo = 0 THEN 'M' END as sexo, a.externalID
                FROM clube b
                INNER JOIN contratos_jogador c ON c.clube = b.ID
                INNER JOIN jogador a ON a.ID = c.jogador
                LEFT JOIN paises p ON a.Pais = p.id
                LEFT JOIN posicoes o ON c.posicaoBase = o.ID 
                WHERE b.Pais = :pais" . $orderClause;
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(":pais", $idPais);
                $stmt->execute();
                return $stmt;
            } else if($idLiga != null){
                $query = "SELECT DISTINCT a.ID as idJogador, a.Nome as nomeJogador, FLOOR((DATEDIFF(CURDATE(), a.Nascimento))/365) as Idade, o.Sigla as posicao, c.titularidade, c.posicaoBase as codigoPosicaoBase, a.Mentalidade, a.CobradorFalta, a.StringPosicoes, (a.Nivel + c.ModificadorNivel) as Nivel, a.Marcacao, a.Desarme, a.VisaoJogo, a.Movimentacao, a.Cruzamentos, a.Cabeceamento, a.Tecnica, a.ControleBola, a.Finalizacao, a.FaroGol, a.Velocidade, a.Forca, a.Reflexos, a.Seguranca, a.Saidas, a.JogoAereo, a.Lancamentos, a.DefesaPenaltis, a.Determinacao, a.DeterminacaoOriginal, p.bandeira as Nacionalidade, (a.Marcacao + a.Desarme + a.VisaoJogo + a.Movimentacao + a.Cruzamentos + a.Cabeceamento + a.Tecnica + a.ControleBola + a.Finalizacao + a.FaroGol + a.Velocidade + a.Forca + a.Reflexos + a.Seguranca + a.Saidas + a.JogoAereo + a.Lancamentos + a.DefesaPenaltis + a.Determinacao) as somaAtributos, a.Nascimento, b.Nome as Time, b.ID as idTime, CASE WHEN a.sexo = 1 THEN 'F' WHEN a.sexo = 0 THEN 'M' END as sexo, a.externalID
                FROM clube b
                INNER JOIN contratos_jogador c ON c.clube = b.ID
                INNER JOIN jogador a ON a.ID = c.jogador
                LEFT JOIN paises p ON a.Pais = p.id
                LEFT JOIN posicoes o ON c.posicaoBase = o.ID 
                WHERE b.liga = :liga" . $orderClause;
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(":liga", $idLiga);
                $stmt->execute();
                return $stmt;
            }

            return false;
        }

        function maisValiosos($from_record_num, $records_per_page){
            $query = "SELECT j.id, j.Nome as nomeJogador, s.Nome as posicaoBase, j.StringPosicoes as stringPosicoes, j.Pais as nacionalidade, p.Bandeira as bandeiraJogador, FLOOR(DATEDIFF(NOW(),j.Nascimento)/365) as idade, c.Escudo as escudo, o.clube, j.valor, j.Nivel, j.sexo
            FROM jogador j
            LEFT JOIN paises p ON j.Pais = p.ID
            LEFT JOIN contratos_jogador o ON (o.jogador = j.ID AND o.tipoContrato = 0)
            LEFT JOIN clube c ON (o.clube = c.ID AND c.status = 0)
            LEFT JOIN posicoes s ON o.posicaoBase = s.ID
            ORDER BY valor DESC LIMIT {$from_record_num},{$records_per_page}";
            $stmt = $this->conn->prepare($query);
            $stmt->execute();
            return $stmt;
        }

        public function alterarValor($id, $valor){
            $query = "UPDATE " . $this->table_name . " SET valor = :valor WHERE ID = :id";
            $stmt = $this->conn->prepare($query);
            $id = (int)$id;
            $valor = (float)$valor;
            $stmt->bindParam(':valor', $valor);
            $stmt->bindParam(':id', $id, PDO::PARAM_INT);
            return $stmt->execute();
        }

        function pesquisaAvancada($nivelMin, $nivelMax, $idadeMin, $idadeMax, $cobrancaFalta, $disponivel, $nome, $nacionalidade, $mentalidade, $stringPosicoes, $seletorPosicoes, $semclube, $valorMin, $valorMax, $sexo, $apenasConfusa, $usuarioLogado, $liga){

            $nivelMin = htmlspecialchars(strip_tags((string)($nivelMin ?? '')));
            $nivelMax = htmlspecialchars(strip_tags((string)($nivelMax ?? '')));
            $idadeMin = htmlspecialchars(strip_tags((string)($idadeMin ?? '')));
            $idadeMax = htmlspecialchars(strip_tags((string)($idadeMax ?? '')));
            $cobrancaFalta = (!empty($cobrancaFalta)) ? 1 : null;
            $disponivel = (!empty($disponivel)) ? 1 : null;
            $nome = (!empty($nome) && trim((string)$nome) !== '') ? trim(htmlspecialchars(strip_tags((string)$nome))) : null;
            $nacionalidade = (!empty($nacionalidade) && (int)$nacionalidade > 0) ? (int)$nacionalidade : null;
            $mentalidade = (!empty($mentalidade) && (int)$mentalidade > 0) ? (int)$mentalidade : null;
            $stringPosicoes = htmlspecialchars(strip_tags((string)($stringPosicoes ?? '')));
            $seletorPosicoes = (!empty($seletorPosicoes)) ? 1 : null;
            $semclube = (!empty($semclube)) ? 1 : null;
            $valorMin = htmlspecialchars(strip_tags((string)($valorMin ?? '')));
            $valorMax = htmlspecialchars(strip_tags((string)($valorMax ?? '')));
            $sexo = htmlspecialchars(strip_tags((string)($sexo ?? '')));
            $apenasConfusa = (!empty($apenasConfusa)) ? 1 : null;
            $liga = (!empty($liga) && (int)$liga > 0) ? (int)$liga : null;

            //converter stringPosicoes para cada posicao
            $splitPosicoes = str_split($stringPosicoes);
            $arrayPosicoes = array();
            foreach($splitPosicoes as $indice => $posicao){
                if($posicao == 1){
                    $arrayPosicoes[] = $this->posicaoPorCodigo($indice + 1);
                }
            }

            $subquery = '';
            if($cobrancaFalta !== null){
                $subquery .= ' AND cobrancaFalta <> "-" ';
            }

            if($disponivel !== null){
                $subquery .= ' AND disponibilidade = "Sim" ';
            } else {
              $subquery .= ' AND disponibilidade <> "Aposentado" AND disponibilidade <> "Expatriado" AND disponibilidade <> "Falecido" ';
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

            if(strcmp($stringPosicoes,"000000000000000") != 0){
                if($seletorPosicoes !== null){
                    //contem todas as posicoes
                    foreach($arrayPosicoes as $pos){
                        $subquery .= ' AND posicoes LIKE "%'.$pos.'%" ';
                    }

                } else {

                    //contem qualquer uma das posicoes
                    $subquery .= ' AND (';
                    foreach($arrayPosicoes as $pos){
                        $subquery .= 'posicoes LIKE "%'.$pos.'%" OR ';
                    }
                    $subquery .= ' 1 = 2 )';

                }
            }


            $query = "SELECT t1.*, d.Nome as nomeClube, d.Escudo as escudoClube FROM (SELECT j.ID as idJogador, j.Nome as nomeJogador, FLOOR(DATEDIFF(NOW(),j.Nascimento)/365) as idadeJogador, m.Nome as mentalidade, r.Nome as cobrancaFalta, j.Sexo as sexoJogador, j.Pais as nacionalidade,
            CONCAT(CASE WHEN SUBSTRING(j.StringPosicoes,1,1) = 0 THEN '' ELSE 'G-' END,
            CASE WHEN SUBSTRING(j.StringPosicoes,2,1) = 0 THEN '' ELSE 'LD-' END,
            CASE WHEN SUBSTRING(j.StringPosicoes,3,1) = 0 THEN '' ELSE 'LE-' END,
            CASE WHEN SUBSTRING(j.StringPosicoes,4,1) = 0 THEN '' ELSE 'Z-' END,
            CASE WHEN SUBSTRING(j.StringPosicoes,5,1) = 0 THEN '' ELSE 'AD-' END,
            CASE WHEN SUBSTRING(j.StringPosicoes,6,1) = 0 THEN '' ELSE 'AE-' END,
            CASE WHEN SUBSTRING(j.StringPosicoes,7,1) = 0 THEN '' ELSE 'V-' END,
            CASE WHEN SUBSTRING(j.StringPosicoes,8,1) = 0 THEN '' ELSE 'MD-' END,
            CASE WHEN SUBSTRING(j.StringPosicoes,9,1) = 0 THEN '' ELSE 'ME-' END,
            CASE WHEN SUBSTRING(j.StringPosicoes,10,1) = 0 THEN '' ELSE 'MC-' END,
            CASE WHEN SUBSTRING(j.StringPosicoes,11,1) = 0 THEN '' ELSE 'PD-' END,
            CASE WHEN SUBSTRING(j.StringPosicoes,12,1) = 0 THEN '' ELSE 'PE-' END,
            CASE WHEN SUBSTRING(j.StringPosicoes,13,1) = 0 THEN '' ELSE 'MA-' END,
            CASE WHEN SUBSTRING(j.StringPosicoes,14,1) = 0 THEN '' ELSE 'Am-' END,
            CASE WHEN SUBSTRING(j.StringPosicoes,15,1) = 0 THEN '' ELSE 'Aa-' END) as posicoes, j.StringPosicoes as stringPosicoes,
            j.valor, j.Nivel as nivel, CASE WHEN j.disponibilidade = -1 THEN 'Aposentado' WHEN j.disponibilidade = 0 THEN 'Não' WHEN j.disponibilidade = -2 THEN 'Expatriado' WHEN j.disponibilidade = -3 THEN 'Falecido' ELSE 'Sim' END as disponibilidade, p.bandeira, q.bandeira as bandeiraClube, q.ID as paisClube, CASE WHEN b.ID is not NULL THEN b.ID ELSE 0 END as idClube, b.liga as idLiga, l.Nome as ligaClube, CASE WHEN c.posicaoBase <> 0 THEN o.Nome ELSE '' END as posicaoBaseJogador, j.Mentalidade as mentalidadeIndex, p.ranqueavel, CASE WHEN p.dono <> :usuarioLogado THEN 0 ELSE 1 END as donoJogador, CASE WHEN q.dono = :usuarioLogadoClube THEN 1 ELSE 0 END as donoClubeAtual, c.tipoContrato, COALESCE(c.clubeVinculado, 0) as idClubeVinculado, COALESCE(c.clubeVinculado, 0) as idDonoVinculado, clOrig.Nome as nomeClubeOrigem, CASE WHEN c.clubeVinculado IS NOT NULL AND c.clubeVinculado <> 0 AND c.clubeVinculado <> COALESCE(c.clube, 0) THEN 1 ELSE 0 END as estaEmprestado
            FROM jogador j
            LEFT JOIN paises p ON j.Pais = p.id
            LEFT JOIN contratos_jogador c ON j.ID = c.jogador AND c.tipoContrato = 0
            LEFT JOIN clube b ON b.ID = c.clube
            LEFT JOIN clube clOrig ON clOrig.ID = c.clubeVinculado
            LEFT JOIN paises q ON b.Pais = q.ID
            LEFT JOIN liga l ON l.ID = b.liga
            LEFT JOIN posicoes o ON o.ID = c.posicaoBase
            LEFT JOIN mentalidade m ON m.ID = j.Mentalidade
            LEFT JOIN cobrador r ON r.ID = j.CobradorFalta) t1
            LEFT JOIN clube d ON d.ID = t1.idClube
            WHERE (tipoContrato = 0 OR tipoContrato is NULL) AND nivel >= :nivelMin AND nivel <= :nivelMax AND
                idadeJogador >= :idadeMin AND idadeJogador <= :idadeMax AND valor <= :valorMax AND valor >= :valorMin AND sexoJogador = :sexo " . $subquery;


            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':nivelMin',$nivelMin);
            $stmt->bindParam(':nivelMax',$nivelMax);
            $stmt->bindParam(':idadeMin',$idadeMin);
            $stmt->bindParam(':idadeMax',$idadeMax);
            $stmt->bindParam(':valorMin',$valorMin);
            $stmt->bindParam(':valorMax',$valorMax);
            $stmt->bindParam(':usuarioLogado',$usuarioLogado);
            $stmt->bindParam(':usuarioLogadoClube',$usuarioLogado);
            $stmt->bindParam(':sexo',$sexo);
            if($mentalidade !== null){
                $stmt->bindParam(':mentalidade',$mentalidade);
            }
            if($liga !== null){
                $stmt->bindParam(':liga',$liga);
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


        function disponibilizar($idJogador){
            $idJogador = htmlspecialchars(strip_tags($idJogador));

            $query = "UPDATE jogador SET disponibilidade = ABS(disponibilidade - 1) WHERE ID = ?";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(1,$idJogador);
            if($stmt->execute()){
                return true;
            } else {
                return false;
            }
        }

        function aposentar($idJogador,$idClube){
            $idJogador = htmlspecialchars(strip_tags($idJogador));
            $idClube = htmlspecialchars(strip_tags($idClube));

            $error_count = 0;
            $query = "UPDATE jogador SET disponibilidade = -1 WHERE ID = ?";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(1,$idJogador);
            if($stmt->execute()){
            } else {
                $error_count++;
            }

            if($this->demitir($idJogador,$idClube)){

            } else {
                $error_count++;
            }

            if($error_count > 0){
                return false;
            } else {
                return true;
            }


        }
		
		function expatriar($idJogador,$idClube){
            $idJogador = htmlspecialchars(strip_tags($idJogador));
            $idClube = htmlspecialchars(strip_tags($idClube));

            $error_count = 0;
            $query = "UPDATE jogador SET disponibilidade = -2 WHERE ID = ?";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(1,$idJogador);
            if($stmt->execute()){
            } else {
                $error_count++;
            }

            if($this->demitir($idJogador,$idClube)){

            } else {
                $error_count++;
            }

            if($error_count > 0){
                return false;
            } else {
                return true;
            }


        }

        function falecer($idJogador, $idClube = null, $dataFalecimento = null, $propagarVinculo = true){
            $idJogador = (int)htmlspecialchars(strip_tags((string)$idJogador));
            if (empty($dataFalecimento)) {
                $dataFalecimento = date('Y-m-d');
            } else {
                $dataFalecimento = htmlspecialchars(strip_tags((string)$dataFalecimento));
            }

            $error_count = 0;
            $query = "UPDATE jogador SET disponibilidade = -3, data_falecimento = ? WHERE ID = ?";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(1, $dataFalecimento);
            $stmt->bindParam(2, $idJogador);
            if(!$stmt->execute()){
                $error_count++;
            }

            // Buscar todos os contratos existentes (clubes e seleções) para demitir e registrar histórico
            $queryContratos = "SELECT clube FROM contratos_jogador WHERE jogador = ?";
            $stmtContratos = $this->conn->prepare($queryContratos);
            $stmtContratos->bindParam(1, $idJogador);
            $stmtContratos->execute();
            $clubes = $stmtContratos->fetchAll(PDO::FETCH_COLUMN);

            if(!empty($clubes)){
                foreach($clubes as $clubeId){
                    if((int)$clubeId > 0){
                        $this->demitir($idJogador, (int)$clubeId);
                    }
                }
            }

            // Garantir a remoção de qualquer contrato residual (incluindo tipoContrato de seleções)
            $queryLimparContratos = "DELETE FROM contratos_jogador WHERE jogador = ?";
            $stmtLimpar = $this->conn->prepare($queryLimparContratos);
            $stmtLimpar->bindParam(1, $idJogador);
            $stmtLimpar->execute();

            if ($propagarVinculo) {
                try {
                    $stmtTec = $this->conn->prepare("SELECT ID, disponibilidade FROM tecnico WHERE id_jogador = ? LIMIT 1");
                    $stmtTec->execute([$idJogador]);
                    $rowTec = $stmtTec->fetch(PDO::FETCH_ASSOC);
                    if ($rowTec && (int)$rowTec['ID'] > 0 && (int)$rowTec['disponibilidade'] !== -3) {
                        require_once __DIR__ . '/tecnico.php';
                        $tecObj = new Tecnico($this->conn);
                        $tecObj->falecer((int)$rowTec['ID'], null, $dataFalecimento, false);
                    }
                } catch (Exception $e) {}
            }

            if($error_count > 0){
                return false;
            } else {
                return true;
            }
        }



        function demitir($idJogador,$idClube){
            $idJogador = (int)$idJogador;
            $idClube = (int)$idClube;

            if ($idJogador <= 0 || $idClube <= 0) {
                return true;
            }

            //verificar tipo transferencia
            $query_origem = "SELECT tipoContrato, clubeVinculado FROM contratos_jogador WHERE jogador=:jogador AND clube=:clube";

            $stmt = $this->conn->prepare( $query_origem );
            $stmt->bindParam(":jogador", $idJogador);
            $stmt->bindParam(":clube", $idClube);
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if($row == false){
                return true;
            }

            $tipoContrato = $row['tipoContrato'];
            $clubeVinculado = $row['clubeVinculado'];

            $error_count = 0;
				
		
            if($clubeVinculado == 0){
                $query_contrato = "DELETE FROM
                            contratos_jogador
                        WHERE
                            jogador=:jogador AND clube=:clube";
                $stmt = $this->conn->prepare( $query_contrato );
                $stmt->bindParam(":jogador", $idJogador);
                $stmt->bindParam(":clube", $idClube);
                if($stmt->execute()){
                } else {
                    $error_count++;
                }
            } else {
                $query_contrato = "UPDATE contratos_jogador SET clube = :clubeVinculado, titularidade = -1, capitao = 0, cobrancaPenalti = 0, encerramento = '0000-00-00', clubeVinculado = 0 
                        WHERE
                            jogador=:jogador AND clube=:clube";
                $stmt = $this->conn->prepare( $query_contrato );
                $stmt->bindParam(":jogador", $idJogador);
                $stmt->bindParam(":clube", $idClube);
                $stmt->bindParam(":clubeVinculado", $clubeVinculado);
                if($stmt->execute()){
                } else {
                    $error_count++;
                }
            }

            if ($error_count == 0 && (int)$tipoContrato === 0) {
                $this->limparSuspensoesClube($idJogador);
            }



            if($tipoContrato == 0){
                        $query_transferencia = "INSERT INTO transferencias
                        SET
                            jogador=:jogador, clubeOrigem=:clubeOrigem, clubeDestino=:clubeVinculado, valor=0, tipoTransferencia=:tipoTransferencia, status_execucao=1, emprestimo=0, data=NOW(), encerramento='0000-00-00'";
        $stmt = $this->conn->prepare( $query_transferencia );
        $stmt->bindParam(":jogador", $idJogador);
        $stmt->bindParam(":tipoTransferencia", $tipoContrato);
        $stmt->bindParam(":clubeOrigem", $idClube);
        $stmt->bindParam(":clubeVinculado", $clubeVinculado);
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

        function selectPosicoes() {

            $query = "SELECT * FROM posicoes WHERE id>1";

            $stmt = $this->conn->prepare($query);

            $stmt->execute();

            return $stmt;
        }

        function verificarDono($idJogador){
            $idJogador = htmlspecialchars(strip_tags((string)$idJogador));

            $query = "SELECT p.dono FROM jogador j LEFT JOIN paises p ON j.Pais = p.id WHERE j.ID = ? LIMIT 0,1";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(1,$idJogador);
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $idDono = $row ? $row['dono'] : null;
            return $idDono;

        }

        function verificarNivelAtual($idJogador){
            $idJogador = htmlspecialchars(strip_tags((string)$idJogador));

            $query = "SELECT Nivel FROM jogador WHERE ID = ? LIMIT 0,1";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(1,$idJogador);
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $nivel = $row ? $row['Nivel'] : null;
            return $nivel;

        }

        function verificarStringPosicoesAtual($idJogador){
            $idJogador = htmlspecialchars(strip_tags((string)$idJogador));

            $query = "SELECT StringPosicoes FROM jogador WHERE ID = ? LIMIT 0,1";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(1,$idJogador);
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $pos = $row ? $row['StringPosicoes'] : null;
            return $pos;

        }

        function editarNome($idJogador, $nomeJogador){
            $idJogador = htmlspecialchars(strip_tags((string)($idJogador ?? '')));
            $nomeJogador = trim(html_entity_decode(strip_tags((string)($nomeJogador ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            if(empty($nomeJogador) || empty($idJogador)){
                return false;
            }

            $query = "UPDATE jogador SET Nome = :nome WHERE ID = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(":nome", $nomeJogador);
            $stmt->bindParam(":id", $idJogador);

            return $stmt->execute();
        }

        function editar($idJogador,$idTime,$nomeJogador,$nacionalidadeJogador,$nascimentoJogador,$valorJogador,$posicoesJogador,$nivelJogador,$isDono, $atividadeJogador, $mentalidadeJogador = null, $determinacaoJogador = null, $cobrancaFaltaJogador = null, $encerramentoContrato = null, $foto = null, $desdeContrato = null, $numeroCamisa = null, $dataFalecimento = null){

            $idJogador = htmlspecialchars(strip_tags((string)($idJogador ?? '')));
            $idTime = ($idTime !== null && $idTime !== '') ? htmlspecialchars(strip_tags((string)$idTime)) : null;
            $nomeJogador = trim(html_entity_decode(strip_tags((string)($nomeJogador ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $nacionalidadeJogador = htmlspecialchars(strip_tags((string)($nacionalidadeJogador ?? '')));
            $nascimentoJogador = htmlspecialchars(strip_tags((string)($nascimentoJogador ?? '')));
            $valorJogador = htmlspecialchars(strip_tags((string)($valorJogador ?? '')));
            $nivelJogador = htmlspecialchars(strip_tags((string)($nivelJogador ?? '')));
            $atividadeJogador = htmlspecialchars(strip_tags((string)($atividadeJogador ?? '')));
            $mentalidadeJogador = ($mentalidadeJogador !== null && $mentalidadeJogador !== '') ? htmlspecialchars(strip_tags((string)$mentalidadeJogador)) : null;
            $determinacaoJogador = ($determinacaoJogador !== null && $determinacaoJogador !== '') ? htmlspecialchars(strip_tags((string)$determinacaoJogador)) : null;
            $cobrancaFaltaJogador = ($cobrancaFaltaJogador !== null && $cobrancaFaltaJogador !== '') ? htmlspecialchars(strip_tags((string)$cobrancaFaltaJogador)) : null;
			$encerramentoContrato = ($encerramentoContrato !== null && $encerramentoContrato !== '') ? htmlspecialchars(strip_tags((string)$encerramentoContrato)) : null;
			$foto = ($foto !== null && $foto !== '') ? htmlspecialchars(strip_tags((string)$foto)) : null;
			$desdeContrato = ($desdeContrato !== null && $desdeContrato !== '') ? htmlspecialchars(strip_tags((string)$desdeContrato)) : null;
			$numeroCamisa = ($numeroCamisa !== null && $numeroCamisa !== '') ? htmlspecialchars(strip_tags((string)$numeroCamisa)) : null;
			$dataFalecimento = ($dataFalecimento !== null && $dataFalecimento !== '') ? htmlspecialchars(strip_tags((string)$dataFalecimento)) : null;
			
			if(!is_array($posicoesJogador)){
				$posicoesJogador = explode(",", $posicoesJogador);
			}
			

            if($nivelJogador > 99){
              $nivelJogador = 99;
            }


            if($nivelJogador < 1){
              $nivelJogador = 1;
            }

            $error_count = 0;

            if($mentalidadeJogador != null && $determinacaoJogador != null){

                $nivel = $this->verificarNivelAtual($idJogador);
                $diferenca = $nivel - $nivelJogador;

                if($isDono){
                    $nome = $nomeJogador;
                    $valor = $valorJogador;
                    $nacionalidade = $nacionalidadeJogador;
                    $nascimento = $nascimentoJogador;
                    $atividade = $atividadeJogador;
                    $mentalidade = $mentalidadeJogador;
                    $determinacao = $determinacaoJogador;
                    $cobrancaFalta = $cobrancaFaltaJogador;
					
                    if((int)$atividade === -3){
                        if(empty($dataFalecimento)){
                            $dataFalecimento = date('Y-m-d');
                        }
                    } else {
                        $dataFalecimento = null;
                    }
					

                    if(sizeOf($posicoesJogador)== 0 ){
							$stringPosicoes = $this->verificarStringPosicoesAtual($idJogador);
                        } else {
                        //determinacao string posicoes

                        $stringPosicoes = "";

                        for($i = 0;$i<15;$i++){
                            $codigo = $i+1;
                            if(array_search($codigo,$posicoesJogador) !== false){
                                $stringPosicoes .= "1";
                            } else {
                                $stringPosicoes .= "0";
                            }
                        }
                    }
					
					$valorAtualizado = $this->calcularPasse($idJogador, $nivelJogador, $nascimentoJogador, $cobrancaFaltaJogador, $stringPosicoes);


					if($foto != "" && $foto != null){
						$query_foto = ", foto=:foto";
					} else {
						$query_foto = "";
					}

                $query = "UPDATE jogador SET Nome=:nome, Nascimento=:nascimento, Pais=:nacionalidade, StringPosicoes=:stringPosicoes, valor=:valor, valorAtualizado=:valorAtualizado, Nivel=:nivel, Mentalidade=:mentalidade, Determinacao=:determinacao, DeterminacaoOriginal=:determinacaoOriginal, CobradorFalta=:cobradorFalta, disponibilidade =:disponibilidade, data_falecimento =:dataFalecimento ".$query_foto." WHERE ID = :id";
                    $stmt = $this->conn->prepare($query);
                    $stmt->bindParam(":nome", $nome);
                    $stmt->bindParam(":nascimento", $nascimento);
                    $stmt->bindParam(":nacionalidade",$nacionalidade);
                    $stmt->bindParam(":valor",$valor);
					$stmt->bindParam(":valorAtualizado", $valorAtualizado);
                    $stmt->bindParam(":nivel",$nivelJogador);
                    $stmt->bindParam(":stringPosicoes", $stringPosicoes);
                    $stmt->bindParam(":id", $idJogador);
                    $stmt->bindParam(":cobradorFalta", $cobrancaFalta);
                    $stmt->bindParam(":determinacao", $determinacao);
                    $stmt->bindParam(":determinacaoOriginal", $determinacao);
                    $stmt->bindParam(":mentalidade", $mentalidade);
                    $stmt->bindParam(":disponibilidade", $atividade);
                    $stmt->bindParam(":dataFalecimento", $dataFalecimento);
					if($foto != "" && $foto != null){
						$stmt->bindParam(":foto", $foto);
					} 
					
                    if($stmt->execute()){

                    } else {
                        $error_count++;
                    }

                    if((int)$atividade === -3){
                        // Remover de qualquer contrato existente incluindo clubes e seleções
                        $queryContratos = "SELECT clube FROM contratos_jogador WHERE jogador = ?";
                        $stmtContratos = $this->conn->prepare($queryContratos);
                        $stmtContratos->bindParam(1, $idJogador);
                        $stmtContratos->execute();
                        $clubes = $stmtContratos->fetchAll(PDO::FETCH_COLUMN);

                        if(!empty($clubes)){
                            foreach($clubes as $clubeId){
                                if((int)$clubeId > 0){
                                    $this->demitir($idJogador, (int)$clubeId);
                                }
                            }
                        }

                        // Garantir a remoção de qualquer contrato residual (incluindo seleções)
                        $queryLimparContratos = "DELETE FROM contratos_jogador WHERE jogador = ?";
                        $stmtLimpar = $this->conn->prepare($queryLimparContratos);
                        $stmtLimpar->bindParam(1, $idJogador);
                        $stmtLimpar->execute();

                        try {
                            $stmtTec = $this->conn->prepare("SELECT ID, disponibilidade FROM tecnico WHERE id_jogador = ? LIMIT 1");
                            $stmtTec->execute([(int)$idJogador]);
                            $rowTec = $stmtTec->fetch(PDO::FETCH_ASSOC);
                            if ($rowTec && (int)$rowTec['ID'] > 0 && (int)$rowTec['disponibilidade'] !== -3) {
                                require_once __DIR__ . '/tecnico.php';
                                $tecObj = new Tecnico($this->conn);
                                $tecObj->falecer((int)$rowTec['ID'], null, $dataFalecimento, false);
                            }
                        } catch (Exception $e) {}
                    }

                    if($numeroCamisa !== null){
                         $queryContrato = "UPDATE contratos_jogador SET numeroCamisa = :numeroCamisa WHERE jogador=:jogador AND clube=:clube";
                         $stmt = $this->conn->prepare($queryContrato);
                         $stmt->bindParam(":numeroCamisa", $numeroCamisa);
                         $stmt->bindParam(":jogador", $idJogador);
                         $stmt->bindParam(":clube", $idTime);
                         if($stmt->execute()){
     
                         } else {
                             $error_count++;
                         }
                    }

                    // $queryContrato = "UPDATE contratos_jogador SET ModificadorNivel=ModificadorNivel + :mod WHERE jogador=:jogador";
                    // $stmt = $this->conn->prepare($queryContrato);
                    // $stmt->bindParam(":mod", $diferenca);
                    // $stmt->bindParam(":jogador", $idJogador);
                    // if($stmt->execute()){

                    // } else {
                    //     $error_count++;
                    // }

                } else {

                    if(sizeOf($posicoesJogador)== 0 ){
                        $stringPosicoes = $this->verificarStringPosicoesAtual($idJogador);
                        } else {
                    //determinacao string posicoes

                    $stringPosicoesAtual = $this->verificarStringPosicoesAtual($idJogador);

                    $stringPosicoes = "";

                    for($i = 0;$i<15;$i++){
                        $codigo = $i+1;
                        if(array_search($codigo,$posicoesJogador) !== false){
                            $stringPosicoes .= "1";
                        } else {
                            if(strcmp($stringPosicoesAtual[$i],'1') == 0){
                                $stringPosicoes .= "1";
                            } else {
                                $stringPosicoes .= "0";
                            }
                        }
                    }
                }
				
				$nome = $nomeJogador;
				$nacionalidade = $nacionalidadeJogador;
				
				if($foto != "" && $foto != null){
					$query_foto = ", foto=:foto";
				} else {
					$query_foto = "";
				}

                $query = "UPDATE jogador SET Nome=:nome, StringPosicoes=:stringPosicoes, Nivel=:nivel, Pais=:nacionalidade ".$query_foto." WHERE ID = :id";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(":nivel",$nivelJogador);
                $stmt->bindParam(":stringPosicoes", $stringPosicoes);
                $stmt->bindParam(":id", $idJogador);
					if($foto != "" && $foto != null){
						$stmt->bindParam(":foto", $foto);
					} 
				$stmt->bindParam(":nome", $nome);
				$stmt->bindParam(":nacionalidade",$nacionalidade);
                if($stmt->execute()){
                } else {
                    $error_count++;
                }

                if($numeroCamisa !== null){
                    $queryContrato = "UPDATE contratos_jogador SET numeroCamisa = :numeroCamisa WHERE jogador=:jogador AND clube=:clube";
                    $stmt = $this->conn->prepare($queryContrato);
                    $stmt->bindParam(":numeroCamisa", $numeroCamisa);
                    $stmt->bindParam(":jogador", $idJogador);
                    $stmt->bindParam(":clube", $idTime);
                    if($stmt->execute()){

                    } else {
                        $error_count++;
                    }
               }



                $queryContrato = "UPDATE contratos_jogador SET ModificadorNivel=ModificadorNivel + :mod WHERE jogador=:jogador";
                $stmt = $this->conn->prepare($queryContrato);
                $stmt->bindParam(":mod", $diferenca);
                $stmt->bindParam(":jogador", $idJogador);
                if($stmt->execute()){

                } else {
                    $error_count++;
                }

                }

            } else {

            if($isDono){
 
                $nivel = $this->verificarNivelAtual($idJogador);
                $modificador = $nivelJogador - $nivel;
                $nome = $nomeJogador;
                $valor = $valorJogador;
                $nacionalidade = $nacionalidadeJogador;
                $nascimento = $nascimentoJogador;
				

                if(sizeOf($posicoesJogador)== 0 ){
                $stringPosicoes = $this->verificarStringPosicoesAtual($idJogador);
                } else {
                //determinacao string posicoes

                $stringPosicoes = "";

                for($i = 0;$i<15;$i++){
                    $codigo = $i+1;
                    if(array_search($codigo,$posicoesJogador) !== false){
                        $stringPosicoes .= "1";
                    } else {
                        $stringPosicoes .= "0";
                    }
                }
            }
			
			$valorAtualizado = $this->calcularPasse($idJogador, $nivelJogador, $nascimentoJogador, null, $stringPosicoes);
			
				// queryfoto
				if($foto != "" && $foto != null){
					$query_foto = ", foto=:foto";
				} else {
					$query_foto = "";
				}

                $query = "UPDATE jogador SET Nome=:nome, Nascimento=:nascimento, Pais=:nacionalidade, StringPosicoes=:stringPosicoes, valor=:valor, valorAtualizado=:valorAtualizado, Nivel=:nivel ".$query_foto." WHERE ID = :id";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(":nome", $nome);
                $stmt->bindParam(":nascimento", $nascimento);
                $stmt->bindParam(":nacionalidade",$nacionalidade);
                $stmt->bindParam(":valor",$valor);
				$stmt->bindParam(":valorAtualizado", $valorAtualizado);
                $stmt->bindParam(":nivel",$nivelJogador);
                $stmt->bindParam(":stringPosicoes", $stringPosicoes);
                $stmt->bindParam(":id", $idJogador);
				if($foto != "" && $foto != null){
					$stmt->bindParam(":foto", $foto);
				} 
                if($stmt->execute()){

                } else {
                    $error_count++;
                }

                if($stmt->execute()){

                } else {
                    $error_count++;
                }

                if($stmt->execute()){

                } else {
                    $error_count++;
                }
            } else {

                $nivel = $this->verificarNivelAtual($idJogador);
                $modificador = $nivelJogador - $nivel;
                $valor = $valorJogador;
				

                if(sizeOf($posicoesJogador)== 0 ){
                    $stringPosicoes = $this->verificarStringPosicoesAtual($idJogador);
                    } else {
                //determinacao string posicoes

                $stringPosicoesAtual = $this->verificarStringPosicoesAtual($idJogador);

                $stringPosicoes = "";

                for($i = 0;$i<15;$i++){
                    $codigo = $i+1;
                    if(array_search($codigo,$posicoesJogador) !== false){
                        $stringPosicoes .= "1";
                    } else {
                        if(strcmp($stringPosicoesAtual[$i],'1') == 0){
                            $stringPosicoes .= "1";
                        } else {
                            $stringPosicoes .= "0";
                        }
                    }
                }
            }
			
			$valorAtualizado = $this->calcularPasse($idJogador, $nivelJogador, null, null, $stringPosicoes);
			
				// queryfoto
				if($foto != "" && $foto != null){
					$query_foto = ", foto=:foto";
				} else {
					$query_foto = "";
				}

                $query = "UPDATE jogador SET StringPosicoes=:stringPosicoes, valorAtualizado=:valorAtualizado, valor=:valor ".$query_foto." WHERE ID = :id";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(":valor",$valor);
				$stmt->bindParam(":valorAtualizado",$valorAtualizado);
                $stmt->bindParam(":stringPosicoes", $stringPosicoes);
                $stmt->bindParam(":id", $idJogador);
				if($foto != "" && $foto != null){
					$stmt->bindParam(":foto", $foto);
				} 
					
					
                if($stmt->execute()){

                } else {
                    $error_count++;
                }

                $queryContrato = "UPDATE contratos_jogador SET ModificadorNivel=:mod WHERE jogador=:jogador AND clube=:clube";
                $stmt = $this->conn->prepare($queryContrato);
                $stmt->bindParam(":mod", $modificador);
                $stmt->bindParam(":clube", $idTime);
                $stmt->bindParam(":jogador", $idJogador);
                if($stmt->execute()){

                } else {
                    $error_count++;
                }

                if($stmt->execute()){

                } else {
                    $error_count++;
                }
            }

        }
		
		if($isDono && $encerramentoContrato != null && !empty($idTime)){
			if($this->alterarContrato($idJogador,$idTime, $encerramentoContrato)){

            } else {
                $error_count++;
            }
		}
		
		if($isDono && $desdeContrato != null){
			if($this->alterarInicioContrato($idJogador,$idTime, $desdeContrato)){

            } else {
                $error_count++;
            }
		}

        if($numeroCamisa !== null){
            $queryContrato = "UPDATE contratos_jogador SET numeroCamisa = :numeroCamisa WHERE jogador=:jogador AND clube=:clube";
            $stmt = $this->conn->prepare($queryContrato);
            $stmt->bindParam(":numeroCamisa", $numeroCamisa);
            $stmt->bindParam(":jogador", $idJogador);
            $stmt->bindParam(":clube", $idTime);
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

        private function isConnectionLost(\PDOException $e){
            $mysqlCode = isset($e->errorInfo[1]) ? (int)$e->errorInfo[1] : 0;
            if (in_array($mysqlCode, [2006, 2013], true)) {
                return true;
            }
            $msg = $e->getMessage();
            return (stripos($msg, 'server has gone away') !== false || stripos($msg, 'Lost connection') !== false);
        }

        private function reconnectDatabase(){
            try {
                if (!class_exists('Database')) {
                    $dbConfig = dirname(__DIR__) . '/config/database.php';
                    if (file_exists($dbConfig)) {
                        require_once $dbConfig;
                    }
                }
                if (class_exists('Database')) {
                    $database = new Database();
                    $newConn = $database->getConnection();
                    if ($newConn) {
                        $this->conn = $newConn;
                        return true;
                    }
                }
            } catch (\Throwable $e) {
                error_log("Erro ao reconectar banco em Jogador: " . $e->getMessage());
            }
            return false;
        }

        private function runWithReconnect(callable $fn){
            try {
                return $fn();
            } catch (\PDOException $e) {
                if ($this->isConnectionLost($e) && $this->reconnectDatabase()) {
                    return $fn();
                }
                throw $e;
            }
        }

        function readInfo($idJogador){

            $idJogadorInt = (int)htmlspecialchars(strip_tags((string)$idJogador));

            $defaultBase = [
                'nome' => '', 'idPais' => 0, 'nascimento' => '', 'stringPosicoes' => '', 'valor' => 0, 'idade' => 0,
                'bandeiraPais' => '', 'Pais' => '', 'Marcacao' => 0, 'Desarme' => 0, 'VisaoJogo' => 0, 'Movimentacao' => 0,
                'Cruzamentos' => 0, 'Cabeceamento' => 0, 'Tecnica' => 0, 'ControleBola' => 0, 'Finalizacao' => 0, 'FaroGol' => 0,
                'Velocidade' => 0, 'Forca' => 0, 'Reflexos' => 0, 'Seguranca' => 0, 'Saidas' => 0, 'JogoAereo' => 0,
                'Lancamentos' => 0, 'DefesaPenaltis' => 0, 'Nivel' => 0, 'foto' => '', 'donoPais' => 0, 'lesionado_ate' => null,
                'disponibilidade' => 0, 'data_falecimento' => null, 'sexo' => 0
            ];
            $defaultContrato = [
                'logoLiga' => '', 'tier' => '', 'liga' => 'Sem clube', 'escudoTime' => '',
                'idTime' => 0, 'time' => 'Sem clube', 'paisTime' => 0, 'nomePaisTime' => '',
                'bandeiraPaisTime' => '', 'idLiga' => 0, 'fimContrato' => '', 'salario' => 0,
                'numeroCamisa' => null
            ];
            $defaultExtras = [
                'inicioContrato' => '',
                'golsSelecao' => 0,
                'amarelosSelecao' => 0,
                'vermelhosSelecao' => 0,
                'golsTime' => 0,
                'amarelosTime' => 0,
                'vermelhosTime' => 0,
                'jogosTime' => 0
            ];

            if ($idJogadorInt <= 0) {
                return array_merge($defaultBase, $defaultContrato, $defaultExtras);
            }

            return $this->runWithReconnect(function() use ($idJogadorInt, $defaultBase, $defaultContrato, $defaultExtras) {
                $queryBase = "SELECT j.Nome as nome, j.Pais as idPais, j.Nascimento as nascimento, j.StringPosicoes as stringPosicoes, j.valor, j.disponibilidade, j.data_falecimento, CASE WHEN j.data_falecimento IS NOT NULL THEN FLOOR((DATEDIFF(j.data_falecimento, j.Nascimento))/365) ELSE FLOOR((DATEDIFF(CURDATE(), j.Nascimento))/365) END as idade, p.bandeira as bandeiraPais, p.nome as Pais, j.Marcacao, j.Desarme, j.VisaoJogo, j.Movimentacao, j.Cruzamentos, j.Cabeceamento, j.Tecnica, j.ControleBola, j.Finalizacao, j.FaroGol, j.Velocidade, j.Forca, j.Reflexos, j.Seguranca, j.Saidas, j.JogoAereo, j.Lancamentos, j.DefesaPenaltis, j.Nivel, j.foto, j.Sexo as sexo, p.dono as donoPais, j.lesionado_ate FROM jogador j LEFT JOIN paises p ON j.Pais = p.id WHERE j.ID = ?";
                $stmt = $this->conn->prepare($queryBase);
                $stmt->bindValue(1, $idJogadorInt, PDO::PARAM_INT);
                $stmt->execute();
                $resultBase = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$resultBase) {
                    return array_merge($defaultBase, $defaultContrato, $defaultExtras);
                }

                $queryContrato = "SELECT l.logo as logoLiga, l.tier as tier, l.nome as liga, c.Escudo as escudoTime, j.clube as idTime, c.Nome as time, c.Pais as paisTime, p.nome as nomePaisTime, p.bandeira as bandeiraPaisTime, c.liga as idLiga, j.encerramento as fimContrato, j.salario, j.numeroCamisa FROM contratos_jogador j LEFT JOIN clube c ON c.ID = j.clube LEFT JOIN liga l ON c.liga = l.ID LEFT JOIN paises p ON p.id = c.Pais WHERE jogador = ? AND tipoContrato = 0";
                $stmt = $this->conn->prepare($queryContrato);
                $stmt->bindValue(1, $idJogadorInt, PDO::PARAM_INT);
                $stmt->execute();
                $resultContrato = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$resultContrato) {
                    $resultContrato = $defaultContrato;
                }

                if ((int)($resultContrato['idTime'] ?? 0) > 0) {
                    $queryTransferencia = "SELECT data as inicioContrato FROM transferencias
                    WHERE jogador=? AND clubeDestino=? ORDER BY data DESC LIMIT 0,1";
                    $stmt = $this->conn->prepare($queryTransferencia);
                    $stmt->bindValue(1, $idJogadorInt, PDO::PARAM_INT);
                    $stmt->bindValue(2, (int)$resultContrato['idTime'], PDO::PARAM_INT);
                    $stmt->execute();
                    $resultTransferencia = $stmt->fetch(PDO::FETCH_ASSOC);
                    if (!$resultTransferencia) {
                        $resultTransferencia = ['inicioContrato' => ''];
                    }
                } else {
                    $resultTransferencia = ['inicioContrato' => ''];
                }

                $queryEventosSelecao = "SELECT
                    COALESCE(SUM(CASE WHEN tipo = 1 THEN 1 ELSE 0 END), 0) as golsSelecao,
                    COALESCE(SUM(CASE WHEN tipo = 2 THEN 1 ELSE 0 END), 0) as amarelosSelecao,
                    COALESCE(SUM(CASE WHEN tipo = 3 THEN 1 ELSE 0 END), 0) as vermelhosSelecao
                    FROM jogos_eventos
                    WHERE id_jogador = ?";
                $stmt = $this->conn->prepare($queryEventosSelecao);
                $stmt->bindValue(1, $idJogadorInt, PDO::PARAM_INT);
                $stmt->execute();
                $resultEventosSelecao = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!is_array($resultEventosSelecao)) {
                    $resultEventosSelecao = ['golsSelecao' => 0, 'amarelosSelecao' => 0, 'vermelhosSelecao' => 0];
                }

                $queryEventosTime = "SELECT
                    COALESCE(SUM(CASE WHEN tipo = 1 THEN 1 ELSE 0 END), 0) as golsTime,
                    COALESCE(SUM(CASE WHEN tipo = 2 THEN 1 ELSE 0 END), 0) as amarelosTime,
                    COALESCE(SUM(CASE WHEN tipo = 3 THEN 1 ELSE 0 END), 0) as vermelhosTime
                    FROM jogos_clube_eventos
                    WHERE id_jogador = ?";
                $stmt = $this->conn->prepare($queryEventosTime);
                $stmt->bindValue(1, $idJogadorInt, PDO::PARAM_INT);
                $stmt->execute();
                $resultEventosTime = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!is_array($resultEventosTime)) {
                    $resultEventosTime = ['golsTime' => 0, 'amarelosTime' => 0, 'vermelhosTime' => 0];
                }

                $queryEscalacaoTime = "SELECT count(id_partida) as jogosTime FROM jogos_clube_escalacao
                WHERE id_jogador=? AND (titular = 1 OR entrada_tempo IS NOT NULL)";
                $stmt = $this->conn->prepare($queryEscalacaoTime);
                $stmt->bindValue(1, $idJogadorInt, PDO::PARAM_INT);
                $stmt->execute();
                $resultEscalacaoTime = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!is_array($resultBase)) $resultBase = $defaultBase;
                if (!is_array($resultContrato)) $resultContrato = $defaultContrato;
                if (!is_array($resultTransferencia)) $resultTransferencia = ['inicioContrato' => ''];
                if (!is_array($resultEscalacaoTime)) $resultEscalacaoTime = ['jogosTime' => 0];

                return array_merge($resultBase, $resultContrato, $resultTransferencia, $resultEventosSelecao, $resultEventosTime, $resultEscalacaoTime);
            });
        }
		
		function avaliarPersonalidade($idJogador){
			$idJogadorInt = (int)htmlspecialchars(strip_tags((string)$idJogador));
			
			$array_personalidades = $this->runWithReconnect(function() use ($idJogadorInt) {
				$query = "SELECT `ID`, `nome`, (reflexos/soma) as reflexos, (seguranca/soma) as seguranca, (saidas/soma) as saidas, (jogoAereo/soma) as jogoAereo, (lancamentos/soma) as lancamentos, (defesaPenaltis/soma) as defesaPenaltis, (marcacao/soma) as marcacao, (visaoJogo/soma) as visaoJogo, (cruzamentos/soma) as cruzamentos, (tecnica/soma) as tecnica,(finalizacao/soma) as finalizacao, (velocidade/soma) as velocidade, (desarme/soma) as desarme, (movimentacao/soma) as movimentacao, (cabeceamento/soma) as cabeceamento, (controleBola/soma) as controleBola, (faroGol/soma) as faroGol, (forca/soma) as forca FROM `perfis` 
				UNION
				SELECT jogador.ID, Nome, (reflexos/soma) as reflexos, (seguranca/soma) as seguranca, (saidas/soma) as saidas, (jogoAereo/soma) as jogoAereo, (lancamentos/soma) as lancamentos, (defesaPenaltis/soma) as defesaPenaltis, (marcacao/soma) as marcacao, (visaoJogo/soma) as visaoJogo, (cruzamentos/soma) as cruzamentos, (tecnica/soma) as tecnica,(finalizacao/soma) as finalizacao, (velocidade/soma) as velocidade, (desarme/soma) as desarme, (movimentacao/soma) as movimentacao, (cabeceamento/soma) as cabeceamento, (controleBola/soma) as controleBola, (faroGol/soma) as faroGol, (forca/soma) as forca FROM (SELECT ID, (reflexos+seguranca+saidas+jogoAereo+lancamentos+defesaPenaltis+marcacao+visaoJogo+cruzamentos+tecnica+finalizacao+velocidade+desarme+movimentacao+cabeceamento+controleBola+faroGol+forca) as soma FROM jogador WHERE ID = ?) t1
				LEFT JOIN jogador ON jogador.ID = t1.ID";
				$stmt = $this->conn->prepare($query);
				$stmt->bindValue(1, $idJogadorInt, PDO::PARAM_INT);
				$stmt->execute();
				return $stmt->fetchAll(PDO::FETCH_ASSOC);
			});
			$array_jogador = array_pop($array_personalidades);
			if (!$array_jogador || !is_array($array_jogador)) {
				return [];
			}
			$atributos_jogador = array_slice($array_jogador, 2);
			$soma_norm = 0.0;
			foreach ($atributos_jogador as $v) {
				$soma_norm += (float)($v ?? 0);
			}
			if ($soma_norm <= 0.0) {
				return [];
			}

			$coletor_perc = array();

			foreach($array_personalidades as $personalidade){
				$somatorio_diferenca = 0;
				$atributos_personalidade = array_slice($personalidade,2);
				foreach($atributos_personalidade as $key => $atributo){
					$somatorio_diferenca += abs((float)($atributos_jogador[$key] ?? 0) - (float)($atributo ?? 0));
				}
				$coletor_perc[$personalidade["nome"]] = round(1-$somatorio_diferenca,4)*100;
			} 
			
			arsort($coletor_perc);
			
			
			return(array_slice($coletor_perc,0,3));
					
		}
		
		function avaliarPersonalidadeDinamica($arrayAtributos){
			
			$query = "SELECT `ID`, `nome`, 
						(marcacao/soma) as marcacao, 
						(desarme/soma) as desarme, 
						(visaoJogo/soma) as visaoJogo, 
						(movimentacao/soma) as movimentacao, 
						(cruzamentos/soma) as cruzamentos,
						(cabeceamento/soma) as cabeceamento,			
						(tecnica/soma) as tecnica,
						(controleBola/soma) as controleBola, 
						(finalizacao/soma) as finalizacao, 
						(faroGol/soma) as faroGol, 
						(velocidade/soma) as velocidade, 
						(forca/soma) as forca, 
						
			(reflexos/soma) as reflexos, 
			(seguranca/soma) as seguranca, 
			(saidas/soma) as saidas, 
			(jogoAereo/soma) as jogoAereo, 
			(lancamentos/soma) as lancamentos, 
			(defesaPenaltis/soma) as defesaPenaltis
			 
			 FROM `perfis` ";
			$stmt = $this->conn->prepare($query);
            $stmt->execute();
			
			$array_personalidades = $stmt->fetchAll(PDO::FETCH_ASSOC);
			
			$atributos_jogador = $arrayAtributos;
			$soma_atributos = array_sum($atributos_jogador);
			$atributos_balanceados = array_map(function ($element) use ($soma_atributos) {
				return $element / $soma_atributos;
			}, $atributos_jogador);

			$coletor_perc =array();
			
			foreach($array_personalidades as $personalidade){
				$somatorio_diferenca = 0;
				$atributos_personalidade = array_slice($personalidade,2);
				foreach($atributos_personalidade as $key => $atributo){
					if (array_key_exists($key, $atributos_balanceados)){
						$diferenca = abs($atributos_balanceados[$key] - $atributo);
						$somatorio_diferenca += $diferenca;
					} 
				}
				$coletor_perc[$personalidade["nome"]] =  round(1-$somatorio_diferenca,4)*100;
			} 
			
			arsort($coletor_perc);
			
			
			return(array_slice($coletor_perc,0,3));
				//return $coletor_perc;	
		}

        function readTransferencias($from_record_num,$records_per_page,$idJogador){
            require_once dirname(__DIR__) . '/lib/exclusao_audit.php';
            ensureTransferSnapshotColumns($this->conn);

            $idJogadorInt = (int)htmlspecialchars(strip_tags((string)$idJogador));
            $fromInt = max(0, (int)$from_record_num);
            $limitInt = max(1, (int)$records_per_page);

            return $this->runWithReconnect(function() use ($fromInt, $limitInt, $idJogadorInt) {
                $query = "SELECT t.ID as id, COALESCE(o.Nome, t.clube_origem_nome, 'Clube extinto') as nomeOrigem, COALESCE(o.Escudo, '0.png') as escudoOrigem, o.Pais as paisOrigem, t.clubeOrigem as idOrigem, COALESCE(d.Nome, t.clube_destino_nome, 'Clube extinto') as nomeDestino, COALESCE(d.Escudo, '0.png') as escudoDestino, d.Pais as paisDestino, t.clubeDestino as idDestino, t.data, t.valor, l.Nome as nomeLigaOrigem, l.ID as idLigaOrigem, m.Nome as nomeLigaDestino, m.ID as idLigaDestino, p.bandeira as bandeiraOrigem, q.bandeira as bandeiraDestino, t.emprestimo,
                p.dono as donoOrigem, q.dono as donoDestino
                FROM transferencias t
                LEFT JOIN clube o ON t.clubeOrigem = o.ID
                LEFT JOIN liga l ON o.liga = l.ID
                LEFT JOIN paises p ON o.Pais = p.ID
                LEFT JOIN clube d ON t.clubeDestino = d.ID
                LEFT JOIN liga m ON d.liga = m.ID
                LEFT JOIN paises q ON d.Pais = q.ID
                WHERE t.jogador = ? AND t.status_execucao = 1
                ORDER BY data DESC
                LIMIT {$fromInt},{$limitInt}";
                $stmt = $this->conn->prepare($query);
                $stmt->bindValue(1, $idJogadorInt, PDO::PARAM_INT);

                $stmt->execute();

                return $stmt;
            });

        }

        function countAllTransferencias($idJogador){
            $idJogadorInt = (int)htmlspecialchars(strip_tags((string)$idJogador));
            if ($idJogadorInt <= 0) {
                return 0;
            }

            return $this->runWithReconnect(function() use ($idJogadorInt) {
                $query = "SELECT count(*) FROM transferencias WHERE jogador = ? AND status_execucao = 1";
                $stmt = $this->conn->prepare($query);
                $stmt->bindValue(1, $idJogadorInt, PDO::PARAM_INT);

                $stmt->execute();
                $result = $stmt->fetchColumn();

                return $result;
            });

        }

        function eliminarTransferenciasNegadas(){
            $query = "DELETE FROM transferencias WHERE status_execucao = 3 AND DATEDIFF(CURDATE(), data) > 15";
            $stmt = $this->conn->prepare($query);
            if($stmt->execute()){
                return true;
            } else {
                return false;
            }
        }

        function adicionarTransferenciaHistorica($idJogador, $clubeOrigem, $clubeDestino, $valor, $data, $emprestimo){
            $idJogador = htmlspecialchars(strip_tags($idJogador));
            $clubeOrigem = htmlspecialchars(strip_tags($clubeOrigem));
            $clubeDestino = htmlspecialchars(strip_tags($clubeDestino));
            $valor = htmlspecialchars(strip_tags($valor));
            $data = htmlspecialchars(strip_tags($data));
            $emprestimo = htmlspecialchars(strip_tags($emprestimo));

            $query = "INSERT INTO transferencias SET
                        jogador = :jogador,
                        clubeOrigem = :clubeOrigem,
                        clubeDestino = :clubeDestino,
                        valor = :valor,
                        data = :data,
                        dataConclusao = :dataConclusao,
                        status_execucao = 1,
                        emprestimo = :emprestimo,
                        tipoTransferencia = 0,
                        encerramento = '0000-00-00'";

            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':jogador', $idJogador);
            $stmt->bindParam(':clubeOrigem', $clubeOrigem);
            $stmt->bindParam(':clubeDestino', $clubeDestino);
            $stmt->bindParam(':valor', $valor);
            $stmt->bindParam(':data', $data);
            $stmt->bindParam(':dataConclusao', $data);
            $stmt->bindParam(':emprestimo', $emprestimo);

            if($stmt->execute()){
                return true;
            } else {
                return false;
            }
        }

        function deletarTransferenciaHistorica($idTransferencia, $idJogador){
            $idTransferencia = htmlspecialchars(strip_tags($idTransferencia));
            $idJogador = htmlspecialchars(strip_tags($idJogador));

            $query = "DELETE FROM transferencias WHERE ID = :id AND jogador = :jogador";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':id', $idTransferencia);
            $stmt->bindParam(':jogador', $idJogador);

            if($stmt->execute()){
                return true;
            }
            return false;
        }

        function atualizarTransferenciaHistorica($idTransferencia, $idJogador, $clubeOrigem, $clubeDestino, $valor, $data, $emprestimo){
            $idTransferencia = htmlspecialchars(strip_tags($idTransferencia));
            $idJogador = htmlspecialchars(strip_tags($idJogador));
            $clubeOrigem = htmlspecialchars(strip_tags($clubeOrigem));
            $clubeDestino = htmlspecialchars(strip_tags($clubeDestino));
            $valor = htmlspecialchars(strip_tags($valor));
            $data = htmlspecialchars(strip_tags($data));
            $emprestimo = htmlspecialchars(strip_tags($emprestimo));

            $query = "UPDATE transferencias SET
                        clubeOrigem = :clubeOrigem,
                        clubeDestino = :clubeDestino,
                        valor = :valor,
                        data = :data,
                        dataConclusao = :dataConclusao,
                        emprestimo = :emprestimo
                      WHERE ID = :id AND jogador = :jogador";

            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':clubeOrigem', $clubeOrigem);
            $stmt->bindParam(':clubeDestino', $clubeDestino);
            $stmt->bindParam(':valor', $valor);
            $stmt->bindParam(':data', $data);
            $stmt->bindParam(':dataConclusao', $data);
            $stmt->bindParam(':emprestimo', $emprestimo);
            $stmt->bindParam(':id', $idTransferencia);
            $stmt->bindParam(':jogador', $idJogador);

            if($stmt->execute()){
                return true;
            }
            return false;
        }

        function obterEstatisticasPorClube($idJogador){
            $idJogadorInt = (int)htmlspecialchars(strip_tags((string)$idJogador));
            if ($idJogadorInt <= 0) {
                return [];
            }

            return $this->runWithReconnect(function() use ($idJogadorInt) {
                $estats = [];

                // Query games played per club
                $queryJogos = "SELECT id_time, COUNT(id_partida) as jogos 
                               FROM jogos_clube_escalacao 
                               WHERE id_jogador = ? AND (titular = 1 OR entrada_tempo IS NOT NULL OR entrada_minuto IS NOT NULL)
                               GROUP BY id_time";
                $stmt = $this->conn->prepare($queryJogos);
                $stmt->bindValue(1, $idJogadorInt, PDO::PARAM_INT);
                $stmt->execute();
                while($row = $stmt->fetch(PDO::FETCH_ASSOC)){
                    $estats[$row['id_time']] = [
                        'jogos' => (int)$row['jogos'],
                        'gols' => 0,
                        'amarelos' => 0,
                        'vermelhos' => 0
                    ];
                }

                // Query events (goals, cards) per club
                $queryEventos = "SELECT id_time, tipo, COUNT(id_evento) as qtd 
                                 FROM jogos_clube_eventos 
                                 WHERE id_jogador = ? 
                                 GROUP BY id_time, tipo";
                $stmt = $this->conn->prepare($queryEventos);
                $stmt->bindValue(1, $idJogadorInt, PDO::PARAM_INT);
                $stmt->execute();
                while($row = $stmt->fetch(PDO::FETCH_ASSOC)){
                    $tipo = (int)$row['tipo']; // 1 = goal, 2 = yellow, 3 = red
                    $id_time = $row['id_time'];
                    
                    if (!isset($estats[$id_time])) {
                        $estats[$id_time] = [
                            'jogos' => 0,
                            'gols' => 0,
                            'amarelos' => 0,
                            'vermelhos' => 0
                        ];
                    }
                    
                    if($tipo == 1) $estats[$id_time]['gols'] = (int)$row['qtd'];
                    if($tipo == 2) $estats[$id_time]['amarelos'] = (int)$row['qtd'];
                    if($tipo == 3) $estats[$id_time]['vermelhos'] = (int)$row['qtd'];
                }

                return $estats;
            });
        }

        public function buscarUltimasPartidasJogador($idJogador, $limite = 4){
            $idJogador = (int)$idJogador;
            $limite = (int)$limite;
            if ($idJogador <= 0 || $limite <= 0) {
                return [];
            }

            return $this->runWithReconnect(function() use ($idJogador, $limite) {
                $query = "
                    SELECT 
                        j.id as match_id,
                        j.data as data_jogo,
                        COALESCE(cl.nome, li.nome, cc.nome, 'Competição') as competicao_nome,
                        j.timeA_id,
                        COALESCE(cA.Nome, j.timeA_nome, CONCAT('Time #', j.timeA_id), 'Time A') as timeA_nome,
                        COALESCE(cA.Escudo, '0.png') as timeA_escudo,
                        j.timeA_gols,
                        j.timeB_id,
                        COALESCE(cB.Nome, j.timeB_nome, CONCAT('Time #', j.timeB_id), 'Time B') as timeB_nome,
                        COALESCE(cB.Escudo, '0.png') as timeB_escudo,
                        j.timeB_gols,
                        j.timeA_penaltis,
                        j.timeB_penaltis,
                        j.fase,
                        j.grupo,
                        f.nome as fase_nome,
                        j.simulador_interno,
                        j.competicao_id,
                        j.competicao_tipo,
                        esc.id_time as jogador_time_id,
                        esc.titular as jogador_titular,
                        esc.posicao as jogador_posicao,
                        esc.numero as jogador_numero,
                        esc.entrada_minuto as jogador_entrada_minuto,
                        esc.saida_minuto as jogador_saida_minuto
                    FROM jogos_clube_escalacao esc
                    INNER JOIN jogos_clube j ON esc.id_partida = j.id
                    LEFT JOIN clube cA ON j.timeA_id = cA.ID
                    LEFT JOIN clube cB ON j.timeB_id = cB.ID
                    LEFT JOIN fase f ON j.fase = f.id
                    LEFT JOIN competicao_lista cl ON j.competicao_id = cl.id AND j.simulador_interno = 1
                    LEFT JOIN liga li ON j.competicao_id = li.id AND (j.simulador_interno = 0 OR j.simulador_interno IS NULL) AND j.competicao_tipo = 0
                    LEFT JOIN campeonatos_clube cc ON j.competicao_id = cc.id AND (j.simulador_interno = 0 OR j.simulador_interno IS NULL) AND j.competicao_tipo = 1
                    WHERE esc.id_jogador = :idJogador
                      AND j.status = 1
                      AND (
                          (j.timeA_penaltis IS NULL AND DATE_ADD(j.data, INTERVAL 120 MINUTE) <= NOW())
                          OR
                          (j.timeA_penaltis IS NOT NULL AND DATE_ADD(j.data, INTERVAL 150 MINUTE) <= NOW())
                      )
                    ORDER BY j.data DESC, j.id DESC
                    LIMIT :limite
                ";

                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(':idJogador', $idJogador, PDO::PARAM_INT);
                $stmt->bindParam(':limite', $limite, PDO::PARAM_INT);
                $stmt->execute();
                $partidas = $stmt->fetchAll(PDO::FETCH_ASSOC);

                if (!empty($partidas)) {
                    $matchIds = array_map(function($p) { return (int)$p['match_id']; }, $partidas);
                    $inMatches = implode(',', array_unique($matchIds));

                    $queryEvents = "
                        SELECT id_jogo, tipo, minutos, tempo
                        FROM jogos_clube_eventos
                        WHERE id_jogador = :idJogador AND id_jogo IN ($inMatches)
                        ORDER BY tempo ASC, minutos ASC
                    ";
                    $stmtEv = $this->conn->prepare($queryEvents);
                    $stmtEv->bindParam(':idJogador', $idJogador, PDO::PARAM_INT);
                    $stmtEv->execute();
                    
                    $eventosPorJogo = [];
                    while ($ev = $stmtEv->fetch(PDO::FETCH_ASSOC)) {
                        $mId = (int)$ev['id_jogo'];
                        if (!isset($eventosPorJogo[$mId])) {
                            $eventosPorJogo[$mId] = [
                                'gols' => [],
                                'amarelos' => [],
                                'vermelhos' => []
                            ];
                        }
                        $tipo = (int)$ev['tipo'];
                        $min = (int)$ev['minutos'];
                        if ($tipo === 1) {
                            $eventosPorJogo[$mId]['gols'][] = $min;
                        } elseif ($tipo === 2) {
                            $eventosPorJogo[$mId]['amarelos'][] = $min;
                        } elseif ($tipo === 3) {
                            $eventosPorJogo[$mId]['vermelhos'][] = $min;
                        }
                    }

                    foreach ($partidas as &$p) {
                        $mId = (int)$p['match_id'];
                        $p['gols_jogador'] = isset($eventosPorJogo[$mId]['gols']) ? $eventosPorJogo[$mId]['gols'] : [];
                        $p['amarelos_jogador'] = isset($eventosPorJogo[$mId]['amarelos']) ? $eventosPorJogo[$mId]['amarelos'] : [];
                        $p['vermelhos_jogador'] = isset($eventosPorJogo[$mId]['vermelhos']) ? $eventosPorJogo[$mId]['vermelhos'] : [];
                    }
                }

                return $partidas;
            });
        }

        function desconvocarSub21ForaIdade(){
            $query = "DELETE contratos_jogador FROM contratos_jogador  LEFT JOIN jogador  ON contratos_jogador.jogador = jogador.ID WHERE contratos_jogador.tipoContrato = 2 AND FLOOR((DATEDIFF(CURDATE(), jogador.Nascimento))/365) > 21";
            $stmt = $this->conn->prepare($query);
            if($stmt->execute()){
                return true;
            } else {
                return false;
            }
        }

        function desconvocarSub20ForaIdade(){
            $query = "DELETE contratos_jogador FROM contratos_jogador  LEFT JOIN jogador  ON contratos_jogador.jogador = jogador.ID WHERE contratos_jogador.tipoContrato = 3 AND FLOOR((DATEDIFF(CURDATE(), jogador.Nascimento))/365) > 20";
            $stmt = $this->conn->prepare($query);
            if($stmt->execute()){
                return true;
            } else {
                return false;
            }
        }

        function desconvocarSub18ForaIdade(){
            $query = "DELETE contratos_jogador FROM contratos_jogador  LEFT JOIN jogador  ON contratos_jogador.jogador = jogador.ID WHERE contratos_jogador.tipoContrato = 4 AND FLOOR((DATEDIFF(CURDATE(), jogador.Nascimento))/365) > 18";
            $stmt = $this->conn->prepare($query);
            if($stmt->execute()){
                return true;
            } else {
                return false;
            }
        }

        function verificarAposentadoria($idJogador){
            $idJogador = htmlspecialchars(strip_tags($idJogador));

            $query = "SELECT disponibilidade FROM jogador WHERE ID = ?";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(1,$idJogador);
            $stmt->execute();
            $result = $stmt->fetchColumn();

            if($result < 0){
                return true;
            } else {
                return false;
            }




        }

        function readExpat($from_record_num, $records_per_page, $user_id){
            $user_id = htmlspecialchars(strip_tags($user_id));

            $query = "SELECT * FROM (
			SELECT tf.ID, tf.Nome, tf.Nascimento, tf.Mentalidade, tf.CobradorFalta, tf.StringPosicoes, tf.valor, tf.Nivel, tf.disponibilidade, tf.idPais, tf.idDonoPais, tf.siglaPais, tf.bandeiraPais, tf.posicaoBase as posicaoBase, tf.titularidade, b.Nome as clubeVinculado, d.Nome as clubeEmprestimo, f.Nome as clubeSelecao, tf.determinacaoOriginal, b.Escudo as escudoClubeVinculado, b.ID as idClubeVinculado, tf.Idade, q.dono as donoPaisClube, tf.modificadorNivel FROM ( SELECT
            a.ID, a.Nome, a.Nascimento, m.Nome as Mentalidade, r.Nome as CobradorFalta, a.StringPosicoes, a.valor, a.Nivel, a.disponibilidade, p.id as idPais, p.dono as idDonoPais, p.sigla as siglaPais, p.bandeira as bandeiraPais, c.clube as clubeVinculado, e.clube as clubeEmprestimo, s.clube as clubeSelecao, c.posicaoBase as posicaoBase, c.titularidade, a.determinacaoOriginal, FLOOR((DATEDIFF(CURDATE(), a.Nascimento))/365) as Idade, c.ModificadorNivel as modificadorNivel
            FROM
                " . $this->table_name . " a
            LEFT JOIN paises p ON a.Pais = p.id
            LEFT JOIN contratos_jogador c ON a.ID = c.jogador AND c.tipoContrato = 0
            LEFT JOIN contratos_jogador e ON a.ID = e.jogador AND e.tipoContrato = 1
            LEFT JOIN contratos_jogador s ON a.ID = s.jogador AND s.tipoContrato = 2
            LEFT JOIN mentalidade m ON a.Mentalidade = m.ID
            LEFT JOIN cobrador r ON a.CobradorFalta = r.ID
            ) tf
            LEFT JOIN clube b ON tf.clubeVinculado = b.id
            LEFT JOIN clube d ON tf.clubeEmprestimo = d.id
            LEFT JOIN clube f ON tf.clubeSelecao = f.id
            LEFT JOIN paises q ON b.Pais = q.id
			) t1 WHERE idDonoPais = ? AND ((donoPaisClube <> idDonoPais AND donoPaisClube <> 0) OR (disponibilidade = -2)) ORDER BY Nome ASC
            LIMIT
                {$from_record_num}, {$records_per_page}";

            $stmt = $this->conn->prepare( $query );
            $stmt->bindParam(1, $user_id);
            $stmt->execute();

            return $stmt;
        }


        public function countExpat($dono){

            $dono = htmlspecialchars(strip_tags($dono));


            $query =    "SELECT a.id
                        FROM " . $this->table_name . " a
                            LEFT JOIN paises p ON a.pais = p.id
                            LEFT JOIN contratos_jogador c ON c.jogador = a.ID AND c.tipoContrato = 0
                            LEFT JOIN clube b ON c.clube = b.ID
                            LEFT JOIN paises q ON b.Pais = q.id
                            WHERE p.dono = ? AND q.dono <> p.dono AND q.dono <> 0";



            $stmt = $this->conn->prepare( $query );
            $stmt->bindParam(1,$dono);
            $stmt->execute();

            $num = $stmt->rowCount();

            return $num;
           }

        function readAllExpatAjax($item_pesquisado, $user_id){
            $item_pesquisado = htmlspecialchars(strip_tags($item_pesquisado));
            $user_id = htmlspecialchars(strip_tags($user_id));

            $query = "SELECT * FROM (
                SELECT tf.ID, tf.Nome, tf.Nascimento, tf.Mentalidade, tf.CobradorFalta, tf.StringPosicoes, tf.valor, tf.Nivel, tf.disponibilidade, tf.idPais, tf.idDonoPais, tf.siglaPais, tf.bandeiraPais, tf.posicaoBase as posicaoBase, tf.titularidade, b.Nome as clubeVinculado, d.Nome as clubeEmprestimo, f.Nome as clubeSelecao, tf.determinacaoOriginal, b.Escudo as escudoClubeVinculado, b.ID as idClubeVinculado, tf.Idade, q.dono as donoPaisClube, tf.modificadorNivel FROM ( 
                    SELECT
                        a.ID, a.Nome, a.Nascimento, m.Nome as Mentalidade, r.Nome as CobradorFalta, a.StringPosicoes, a.valor, a.Nivel, a.disponibilidade, p.id as idPais, p.dono as idDonoPais, p.sigla as siglaPais, p.bandeira as bandeiraPais, c.clube as clubeVinculado, e.clube as clubeEmprestimo, s.clube as clubeSelecao, c.posicaoBase as posicaoBase, c.titularidade, a.determinacaoOriginal, FLOOR((DATEDIFF(CURDATE(), a.Nascimento))/365) as Idade, c.ModificadorNivel as modificadorNivel
                    FROM
                        " . $this->table_name . " a
                    LEFT JOIN paises p ON a.Pais = p.id
                    LEFT JOIN contratos_jogador c ON a.ID = c.jogador AND c.tipoContrato = 0
                    LEFT JOIN contratos_jogador e ON a.ID = e.jogador AND e.tipoContrato = 1
                    LEFT JOIN contratos_jogador s ON a.ID = s.jogador AND s.tipoContrato = 2
                    LEFT JOIN mentalidade m ON a.Mentalidade = m.ID
                    LEFT JOIN cobrador r ON a.CobradorFalta = r.ID
                ) tf
                LEFT JOIN clube b ON tf.clubeVinculado = b.id
                LEFT JOIN clube d ON tf.clubeEmprestimo = d.id
                LEFT JOIN clube f ON tf.clubeSelecao = f.id
                LEFT JOIN paises q ON b.Pais = q.id
            ) t1 WHERE idDonoPais = ? AND ((donoPaisClube <> idDonoPais AND donoPaisClube <> 0) OR (disponibilidade = -2)) AND (Nome LIKE ? OR IFNULL(clubeVinculado,'') LIKE ? OR IFNULL(siglaPais,'') LIKE ?) ORDER BY Nome ASC";

            $stmt = $this->conn->prepare( $query );
            $param_search = "%" . $item_pesquisado . "%";
            $stmt->bindParam(1, $user_id);
            $stmt->bindParam(2, $param_search);
            $stmt->bindParam(3, $param_search);
            $stmt->bindParam(4, $param_search);
            $stmt->execute();

            return $stmt;
        }

           public function testeInatividade($idJogador){
                $idJogador = htmlspecialchars(strip_tags($idJogador));

                $query = "SELECT p.ativo FROM jogador j LEFT JOIN contratos_jogador c ON c.jogador = j.ID AND c.tipoContrato = 0 LEFT JOIN clube b ON c.clube = b.ID LEFT JOIN paises p ON b.Pais = p.id WHERE j.ID = ?";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(1,$idJogador);
                $stmt->execute();
                $result = $stmt->fetchColumn();
                if($result == 1){
                    return false;
                } else {
                    return true;
                }
           }

           public function incorporarModificador($idJogador, $novoNivel){
                $idJogador = htmlspecialchars(strip_tags($idJogador));
                $novoNivel = htmlspecialchars(strip_tags($novoNivel));

                $prequery = "SELECT Nivel FROM jogador WHERE ID=:id";
                $stmt = $this->conn->prepare($prequery);
                $stmt->bindParam(":id", $idJogador);
                $stmt->execute();
                $atualNivel = $stmt->fetchColumn();

                $error_count = 0;

                $query = "UPDATE jogador SET Nivel=:nivel WHERE ID=:id";
                $stmt = $this->conn->prepare($query);
                $stmt->bindParam(":id", $idJogador);
                $stmt->bindParam(":nivel", $novoNivel);
                if($stmt->execute()){
                } else {
                    $error_count++;
                }

                $difNivel = $atualNivel - $novoNivel;
                $postquery = "UPDATE contratos_jogador SET ModificadorNivel = ModificadorNivel + :diferenca WHERE jogador=:id";
                $stmt = $this->conn->prepare($postquery);
                $stmt->bindParam(":id", $idJogador);
                $stmt->bindParam(":diferenca", $difNivel);
                if($stmt->execute()){
                } else {
                    $error_count++;
                }

                if($error_count > 0){
                    return false;
                } else {
                    return true;
                }


           }


           public function listaMentalidade(){
            $query = "SELECT ID, Nome FROM mentalidade";
            $stmt = $this->conn->prepare($query);

            $stmt->execute();

            return $stmt;
           }
		   

           public function listaCobradorFalta(){
            $query = "SELECT ID, Nome FROM cobrador";
            $stmt = $this->conn->prepare($query);

            $stmt->execute();

            return $stmt;
           }



        function verificarDonoTimeVinculado($idJogador){
            $idJogador = htmlspecialchars(strip_tags((string)$idJogador));

            $query = "SELECT p.dono FROM jogador j LEFT JOIN contratos_jogador c ON c.jogador = j.ID AND c.tipoContrato = 0 LEFT JOIN clube b ON b.ID = c.clube LEFT JOIN paises p ON b.Pais = p.id WHERE j.ID = ? LIMIT 0,1";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(1,$idJogador);
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $idDono = $row ? $row['dono'] : null;

            return $idDono;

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

        function randomPlayer($codigoPosicao, $nacionalidade, $origemNomes, $origemSobrenomes,$idadeMin,$idadeMax,$nivelMin,$nivelMax,$nivelMed,$idadeMed,$ocorrenciaNomeDuplo, $indiceMiscigenacao, $sexo){

            if($idadeMin == 0){
                $idadeMin = 18;
            }

            if($idadeMax == 0){
                $idadeMax = 36;
            }

            if($nivelMin == 0){
                $nivelMin = 30;
            }

            if($nivelMax == 0){
                $nivelMax = 90;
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

            if($nivelMin > $nivelMax){
                $auxNivel = $nivelMax;
                $idadeMax = $idadeMin;
                $idadeMin = $auxNivel;
            }

            if($idadeMin > $idadeMax){

            }

            $idadeMed = round((($idadeMin + $idadeMax)/2),0);

            $this->nivel = $this->sorteia($nivelMin,$nivelMax,$nivelMed);
            $idade = $this->sorteia($idadeMin,$idadeMax,$idadeMed);
            $this->determinacao = $this->sorteia(1,5);
            $this->cobradorFalta = ($this->sorteia(0,3,-1) == 0 ? 0 : $this->sorteia(1,3));
            $this->mentalidade = $this->sorteia(1,8);
            $this->nascimento = $this->aniversario_reverso($idade);

            if($codigoPosicao == null){
                $codigoPosicao = $this->sorteia(1,15);
            }

            if($codigoPosicao >= 2 && $codigoPosicao <= 4){
                //zagueiro

                //outras posicoes - zagueiro, lateral, ala, volante
                $segundaPosicao = ($this->sorteia(0,3,-1) == 0 ? 0 : $this->sorteia(2,7));
                $terceiraPosicao = ($this->sorteia(0,3,-1) == 0 ? 0 : $this->sorteia(2,7));

                $arrayPos = [$codigoPosicao, $segundaPosicao, $terceiraPosicao];
                $arrayPos = array_unique($arrayPos,SORT_NUMERIC);
                $arrayPos = array_filter($arrayPos);

                //atributos - foco em marcacao, desarme, cabeceamento, forca
                $this->marcacao = $this->sorteia(1,7,8);
                $this->desarme = $this->sorteia(1,7,8);
                $this->cabeceamento = $this->sorteia(1,7,7);
                $this->forca = $this->sorteia(1,5,4);
                $this->velocidade = $this->sorteia(1,5,2);
                $this->visaoJogo = $this->sorteia(1,7,2);
                $this->controleBola = $this->sorteia(1,7,3);
                $this->tecnica = $this->sorteia(1,7,1);
                $this->faroGol = $this->sorteia(1,7,2);
                $this->finalizacao = $this->sorteia(1,7,2);
                $this->cruzamentos = $this->sorteia(1,7,1);
                $this->movimentacao = $this->sorteia(1,7,3);
                $this->reflexos = 0;
                $this->seguranca = 0;
                $this->saidas = 0;
                $this->defesaPenaltis = 0;
                $this->lancamentos = 0;
                $this->jogoAereo = 0;

            } else if($codigoPosicao == 13 || $codigoPosicao == 7 || $codigoPosicao == 10){
                //meia
                //outras posicoes - volante, meia central, meia-lateral, meia-atacante
                $segundaPosicao = ($this->sorteia(0,3,-1) == 0 ? 0 : $this->sorteia(7,13));
                $terceiraPosicao = ($this->sorteia(0,3,-1) == 0 ? 0 : $this->sorteia(7,13));

                $arrayPos = [$codigoPosicao, $segundaPosicao, $terceiraPosicao];
                $arrayPos = array_unique($arrayPos,SORT_NUMERIC);
                $arrayPos = array_filter($arrayPos);

                //atributos - foco em visao de jogo, movimentacao, tecnica, controle bola
                $this->marcacao = $this->sorteia(1,7,3);
                $this->desarme = $this->sorteia(1,7,3);
                $this->cabeceamento = $this->sorteia(1,7,2);
                $this->forca = $this->sorteia(1,5,2);
                $this->velocidade = $this->sorteia(1,5,3);
                $this->visaoJogo = $this->sorteia(1,7,7);
                $this->controleBola = $this->sorteia(1,7,7);
                $this->tecnica = $this->sorteia(1,7,6);
                $this->faroGol = $this->sorteia(1,7,3);
                $this->finalizacao = $this->sorteia(1,7,3);
                $this->cruzamentos = $this->sorteia(1,7,4);
                $this->movimentacao = $this->sorteia(1,7,4);
                $this->reflexos = 0;
                $this->seguranca = 0;
                $this->saidas = 0;
                $this->defesaPenaltis = 0;
                $this->lancamentos = 0;
                $this->jogoAereo = 0;

            } else if($codigoPosicao == 1){
                //goleiro
                $arrayPos = $codigoPosicao;

                //atributos - atributos proprios
                $this->marcacao = 0;
                $this->desarme = 0;
                $this->cabeceamento = 0;
                $this->forca = 0;
                $this->velocidade = 0;
                $this->visaoJogo = 0;
                $this->controleBola = 0;
                $this->tecnica = 0;
                $this->faroGol = 0;
                $this->finalizacao = 0;
                $this->cruzamentos = 0;
                $this->movimentacao = 0;
                $this->reflexos = $this->sorteia(1,10,5);
                $this->seguranca = $this->sorteia(1,10,5);
                $this->saidas = $this->sorteia(1,10,5);
                $this->defesaPenaltis = $this->sorteia(1,10,5);
                $this->lancamentos = $this->sorteia(1,10,5);
                $this->jogoAereo = $this->sorteia(1,10,5);

            } else if($codigoPosicao == 5 || $codigoPosicao == 6 || $codigoPosicao == 8 || $codigoPosicao == 9) {
                //lateral
                //outras posicoes - todas que envolvem lateral avançado, mais volante
                $segundaPosicao = ($this->sorteia(0,3,-1) == 0 ? 0 : $this->sorteia(5,9));
                $terceiraPosicao = ($this->sorteia(0,3,-1) == 0 ? 0 : $this->sorteia(5,9));

                $arrayPos = [$codigoPosicao, $segundaPosicao, $terceiraPosicao];
                $arrayPos = array_unique($arrayPos,SORT_NUMERIC);
                $arrayPos = array_filter($arrayPos);

                //atributos - foco em desarme, movimentacao, cruzamento, controle bola, velocidade
                $this->marcacao = $this->sorteia(1,7,3);
                $this->desarme = $this->sorteia(1,7,5);
                $this->cabeceamento = $this->sorteia(1,7,2);
                $this->forca = $this->sorteia(1,5,2);
                $this->velocidade = $this->sorteia(1,5,6);
                $this->visaoJogo = $this->sorteia(1,7,7);
                $this->controleBola = $this->sorteia(1,7,7);
                $this->tecnica = $this->sorteia(1,7,2);
                $this->faroGol = $this->sorteia(1,7,2);
                $this->finalizacao = $this->sorteia(1,7,3);
                $this->cruzamentos = $this->sorteia(1,7,7);
                $this->movimentacao = $this->sorteia(1,7,7);
                $this->reflexos = 0;
                $this->seguranca = 0;
                $this->saidas = 0;
                $this->defesaPenaltis = 0;
                $this->lancamentos = 0;
                $this->jogoAereo = 0;

            } else {
                //atacante
                //outras posicoes - volante, meia central, meia-lateral, meia-atacante
                $segundaPosicao = ($this->sorteia(0,3,-1) == 0 ? 0 : $this->sorteia(11,15));
                $terceiraPosicao = ($this->sorteia(0,3,-1) == 0 ? 0 : $this->sorteia(11,15));

                $arrayPos = [$codigoPosicao, $segundaPosicao, $terceiraPosicao];
                $arrayPos = array_unique($arrayPos,SORT_NUMERIC);
                $arrayPos = array_filter($arrayPos);

                //atributos - foco em finalizacao, faro de gol, tecnica, cabeceamento
                $this->marcacao = $this->sorteia(1,7,1);
                $this->desarme = $this->sorteia(1,7,1);
                $this->cabeceamento = $this->sorteia(1,7,7);
                $this->forca = $this->sorteia(1,5,3);
                $this->velocidade = $this->sorteia(1,5,3);
                $this->visaoJogo = $this->sorteia(1,7,3);
                $this->controleBola = $this->sorteia(1,7,4);
                $this->tecnica = $this->sorteia(1,7,4);
                $this->faroGol = $this->sorteia(1,7,8);
                $this->finalizacao = $this->sorteia(1,7,7);
                $this->cruzamentos = $this->sorteia(1,7,3);
                $this->movimentacao = $this->sorteia(1,7,4);
                $this->reflexos = 0;
                $this->seguranca = 0;
                $this->saidas = 0;
                $this->defesaPenaltis = 0;
                $this->lancamentos = 0;
                $this->jogoAereo = 0;

            }

            if(!is_array($arrayPos)){
                $valuePos = $arrayPos;
                $arrayPos = array();
                $arrayPos[] = $valuePos;
            }

            $stringPosicoes = "";

            for($i = 0;$i<15;$i++){
                $codigo = $i+1;
                if(array_search($codigo,$arrayPos) !== false){
                    $stringPosicoes .= "1";
                } else {
                    $stringPosicoes .= "0";
                }
            }

            $this->stringPosicoes = $stringPosicoes;
            $this->valor = $this->calcularPasse();

            $this->pais = $nacionalidade;

            //nome e sobrenome
            //chance de nome duplo
            $chanceNomeDuplo = mt_rand(1,100);
            if($chanceNomeDuplo <= $ocorrenciaNomeDuplo){
                $nomeDuplo = true;
            } else {
                $nomeDuplo = false;
            }

            //chance de miscigenacao
            $chanceMiscigenacao = mt_rand(1,100);
            if($chanceMiscigenacao <= $indiceMiscigenacao){
                $this->nomeJogador = $this->geranomes($origemNomes, $origemSobrenomes, $nomeDuplo, $sexo);
            } else {
                $this->nomeJogador = $this->geranomes($origemNomes, $origemNomes, $nomeDuplo, $sexo);
            }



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


        function convocar($idJogador, $selecaoDestino,$tipoContrato){
            $idJogador = htmlspecialchars(strip_tags($idJogador));
            $selecaoDestino = htmlspecialchars(strip_tags($selecaoDestino));
            $tipoContrato = htmlspecialchars(strip_tags($tipoContrato));

            if($tipoContrato == 0){
                $tipoContrato = 1;
            }

            $query = "INSERT INTO contratos_jogador (jogador, clube, posicaoBase, titularidade, capitao, cobrancaPenalti, modificadorNivel, encerramento, salario, tipoContrato, clubeVinculado) VALUES (?, ?, 0, -1, 0, 0, 0, 0, 0, ?, 0) ON DUPLICATE KEY UPDATE jogador = jogador";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(1, $idJogador);
            $stmt->bindParam(2, $selecaoDestino);
            $stmt->bindParam(3, $tipoContrato);
            if($stmt->execute()){
                return true;
            } else {
                return false;
            }

        }


        function modificarPlanilhaImportada($logged_user, $player_index, $player_name, $player_birth, $player_origin, $player_level, $player_ment, $player_fk, $player_det, $player_pos){
          if($player_index == 0){
            return false;
          }

          if($player_index == ""){
            return false;
          }

          if($logged_user == 0){
            return false;
          }

          $player_index = htmlspecialchars(strip_tags($player_index));
          $player_name = htmlspecialchars(strip_tags($player_name));
          $player_birth = htmlspecialchars(strip_tags($player_birth));
          $player_origin = htmlspecialchars(strip_tags($player_origin));
          $player_level = htmlspecialchars(strip_tags($player_level));
          $player_ment = htmlspecialchars(strip_tags($player_ment));
          $player_fk = htmlspecialchars(strip_tags($player_fk));
          $player_det = htmlspecialchars(strip_tags($player_det));
          $player_pos = htmlspecialchars(strip_tags($player_pos));

          if($player_level > 100){
            $player_level = 100;
          }

          if($player_level < 1){
            $player_level = 1;
          }

          if($player_ment > 8){
            $player_ment = 8;
          }

          if($player_ment < 1){
            $player_ment = 1;
          }

          if($player_fk > 3){
            $player_fk = 3;
          }

          if($player_fk < 0){
            $player_fk = 0;
          }

          if($player_det > 5){
            $player_det = 5;
          }

          if($player_det < 1){
            $player_det = 1;
          }

          if($player_pos[0] == 1){
            $player_pos = "100000000000000";
          }

          $queryOrigem = "SELECT id FROM paises WHERE bandeira = :bandeira LIMIT 0, 1";
          $stmt = $this->conn->prepare($queryOrigem);
          $stmt->bindParam(":bandeira", $player_origin);
          $stmt->execute();
          $result = $stmt->fetchColumn();

          $queryCheck = "SELECT CASE WHEN p.dono = :lp AND q.dono = :lp2 THEN 1 WHEN q.dono = :lp3 THEN 0 ELSE -1 END FROM jogador j LEFT JOIN paises p ON p.id = j.Pais LEFT JOIN contratos_jogador c ON c.jogador = j.ID AND c.tipoContrato = 0 LEFT JOIN clube b ON b.ID = c.clube LEFT JOIN paises q ON q.id = b.Pais WHERE j.ID = :id";
          $stmt = $this->conn->prepare($queryCheck);
          $stmt->bindParam(":id", $player_index);
          $stmt->bindParam(":lp", $logged_user);
          $stmt->bindParam(":lp2", $logged_user);
          $stmt->bindParam(":lp3", $logged_user);
          $stmt->execute();
          $checkResult = $stmt->fetchColumn();

          if($checkResult == 1){
            $mainQuery = "UPDATE jogador SET Nome = :nome, Nascimento = :nascimento, CobradorFalta = :cobradorFalta, StringPosicoes = :stringPosicoes, Nivel = :nivel, Mentalidade = :mentalidade, Determinacao = :determinacao, DeterminacaoOriginal = :determinacaoOriginal, Pais = :pais WHERE ID = :id";
            $stmt = $this->conn->prepare($mainQuery);
            $stmt->bindParam(":nome", $player_name);
            $stmt->bindParam(":nascimento", $player_birth);
            $stmt->bindParam(":cobradorFalta", $player_fk);
            $stmt->bindParam(":stringPosicoes", $player_pos);
            $stmt->bindParam(":nivel", $player_level);
            $stmt->bindParam(":mentalidade", $player_ment);
            $stmt->bindParam(":determinacao", $player_det);
            $stmt->bindParam(":determinacaoOriginal", $player_det);
            $stmt->bindParam(":pais", $result);
            $stmt->bindParam(":id", $player_index);
            if($stmt->execute()){
              return true;
            } else {
              return false;
            }

          } else if($checkResult == 0){
            $mainQuery = "UPDATE jogador j LEFT JOIN contratos_jogador c ON c.jogador = j.ID AND c.tipoContrato = 0 SET CobradorFalta = :cobradorFalta, StringPosicoes = :stringPosicoes, c.ModificadorNivel = :nivel - j.Nivel, Mentalidade = :mentalidade, Determinacao = :determinacao, DeterminacaoOriginal = :determinacaoOriginal, Pais = :pais WHERE j.ID = :id";
            $stmt = $this->conn->prepare($mainQuery);
            $stmt->bindParam(":cobradorFalta", $player_fk);
            $stmt->bindParam(":stringPosicoes", $player_pos);
            $stmt->bindParam(":nivel", $player_level);
            $stmt->bindParam(":mentalidade", $player_ment);
            $stmt->bindParam(":determinacao", $player_det);
            $stmt->bindParam(":determinacaoOriginal", $player_det);
            $stmt->bindParam(":pais", $result);
            $stmt->bindParam(":id", $player_index);
            if($stmt->execute()){
              return true;
            } else {
              return false;
            }
          } else {
            return false;
          }


        }


        function randomProgressao(){
          $random_num = mt_rand();
          $progressao = 8;
          if($random_num < 0.04){
            $progressao = 1;
          } else if($random_num <0.08){
            $progressao = 2;
          } else if($random_num <0.12){
            $progressao = 3;
          } else if($random_num <0.16){
            $progressao = 4;
          } else if($random_num <0.18){
            $progressao = 5;
          } else if($random_num < 0.28){
            $progressao = 6;
          } else if($random_num < 0.38){
            $progressao = 7;
          }

          return $progressao;
        }



            function donoJogador($idJogador){
                $idJogador = htmlspecialchars(strip_tags($idJogador));

                    $queryJogador = "SELECT COUNT(p.dono) as checkJogador, p.dono as donoJogador FROM paises p
                    LEFT JOIN jogador j ON j.Pais = p.id
                    WHERE j.ID = ?";
                    $stmtJogador = $this->conn->prepare($queryJogador);
                    $stmtJogador->bindParam(1,$idJogador);
                    $stmtJogador->execute();
                    $rowJogador = $stmtJogador->fetch(PDO::FETCH_ASSOC);
                    $checkJogador = $rowJogador['checkJogador'];

                    if($checkJogador != 0){
                        $idDono = $rowJogador['donoJogador'];
                        return $idDono;
                    } else {
                        return 0;
                    }


            }

            function verificarImpedimentosPartidasEstatisticas($idJogador){
                require_once dirname(__DIR__) . '/lib/exclusao_audit.php';

                $idJogador = (int)$idJogador;
                if($idJogador <= 0){
                    return ['pode' => false, 'motivo' => 'ID de jogador inválido.'];
                }

                $checagens = [
                    ['jogos_clube_escalacao', 'id_jogador = ?', [$idJogador], 'O jogador possui participação/escalação em partidas de clubes.'],
                    ['jogos_escalacao', 'id_jogador = ?', [$idJogador], 'O jogador possui participação/escalação em partidas de seleções.'],
                    ['jogos_clube_eventos', 'id_jogador = ?', [$idJogador], 'O jogador possui gols, cartões ou eventos registrados em partidas de clubes.'],
                    ['jogos_eventos', 'id_jogador = ?', [$idJogador], 'O jogador possui gols, cartões ou eventos registrados em partidas de seleções.'],
                    ['competicao_eventos', 'id_jogador = ?', [$idJogador], 'O jogador possui estatísticas/eventos registrados em competições.'],
                    ['competicao_suspensos', 'id_jogador = ?', [$idJogador], 'O jogador possui registros de suspensões ou lesões em competições.'],
                    ['competicao_alteracoes_log', 'id_jogador_saiu = ? OR id_jogador_entrou = ?', [$idJogador, $idJogador], 'O jogador consta no histórico de alterações de elenco em competições.'],
                    ['tecnico', 'id_jogador = ?', [$idJogador], 'O jogador está vinculado a um perfil de técnico (desvincule antes de excluir).'],
                ];

                try {
                    foreach ($checagens as $chk) {
                        list($tbl, $where, $params, $motivo) = $chk;
                        if (!tabelaExisteNoBanco($this->conn, $tbl)) {
                            continue;
                        }
                        $stmt = $this->conn->prepare("SELECT COUNT(*) FROM {$tbl} WHERE {$where}");
                        $stmt->execute($params);
                        if ((int)$stmt->fetchColumn() > 0) {
                            return ['pode' => false, 'motivo' => $motivo];
                        }
                    }
                    return ['pode' => true, 'motivo' => ''];
                } catch (Exception $e) {
                    error_log("Erro ao verificar estatisticas/partidas do jogador {$idJogador}: " . $e->getMessage());
                    return ['pode' => false, 'motivo' => 'Não foi possível validar o histórico de partidas e estatísticas do jogador com segurança.'];
                }
            }

            function possivelApagarDetalhado($idJogador){
                $idJogador = (int)$idJogador;
                if($idJogador <= 0){
                    return ['pode' => false, 'motivo' => 'ID de jogador inválido.'];
                }

                try {
                    // 1. Contrato ou vínculo com clube/seleção
                    $stmtC = $this->conn->prepare("SELECT COUNT(*) FROM contratos_jogador WHERE jogador = ?");
                    $stmtC->execute([$idJogador]);
                    if((int)$stmtC->fetchColumn() > 0){
                        return ['pode' => false, 'motivo' => 'O jogador possui contrato ativo ou vínculo em clube/seleção.'];
                    }

                    // 2. Propostas/transferências pendentes no mercado
                    $stmtTp = $this->conn->prepare("SELECT COUNT(*) FROM transferencias WHERE jogador = ? AND status_execucao = 0");
                    $stmtTp->execute([$idJogador]);
                    if((int)$stmtTp->fetchColumn() > 0){
                        return ['pode' => false, 'motivo' => 'O jogador possui proposta ou transferência pendente no mercado.'];
                    }

                    // 3. Participação em jogos, gols, cartões, estatísticas e vínculo com técnico
                    return $this->verificarImpedimentosPartidasEstatisticas($idJogador);
                } catch (Exception $e) {
                    error_log("Erro ao verificar travas do jogador {$idJogador}: " . $e->getMessage());
                    return ['pode' => false, 'motivo' => 'Não foi possível validar as dependências do jogador com segurança.'];
                }
            }

            function possivelApagar($idJogador){
                $check = $this->possivelApagarDetalhado($idJogador);
                return !empty($check['pode']);
            }

            function possivelApagarComClube($idJogador, $idClube){
                $idJogador = (int)$idJogador;
                $idClube = (int)$idClube;

                if($idClube <= 0){
                    return $this->possivelApagar($idJogador);
                }

                // 1. Verificar se possui contratos com outros clubes além do clube informado
                $queryContratos = "SELECT COUNT(*) FROM contratos_jogador 
                                   WHERE jogador = ? 
                                     AND (clube <> ? OR (clubeVinculado <> 0 AND clubeVinculado <> ?))";
                $stmtC = $this->conn->prepare($queryContratos);
                $stmtC->execute([$idJogador, $idClube, $idClube]);
                if((int)$stmtC->fetchColumn() > 0){
                    return false;
                }

                // 2. Verificar propostas pendentes
                $stmtTp = $this->conn->prepare("SELECT COUNT(*) FROM transferencias WHERE jogador = ? AND status_execucao = 0");
                $stmtTp->execute([$idJogador]);
                if((int)$stmtTp->fetchColumn() > 0){
                    return false;
                }

                // 3. Verificar participação em gols, partidas e estatísticas
                $statsCheck = $this->verificarImpedimentosPartidasEstatisticas($idJogador);
                return !empty($statsCheck['pode']);
            }

            //apagar jogador e dependências com log de auditoria
            function apagar($idApagar, $userId = 0, $username = ''){
                require_once dirname(__DIR__) . '/lib/exclusao_audit.php';

                $this->ultimo_erro = '';
                $idApagar = (int)$idApagar;
                if($idApagar <= 0){
                    $this->ultimo_erro = 'ID de jogador inválido.';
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
                $nomeJogSnap = ($rowSnap && trim((string)($rowSnap['Nome'] ?? '')) !== '') ? trim((string)$rowSnap['Nome']) : ('Jogador #' . $idApagar);

                try {
                    $this->conn->beginTransaction();

                    if($rowSnap){
                        registrarExclusaoAudit($this->conn, 'jogador', $idApagar, $rowSnap['Nome'] ?? '', $rowSnap, $userId, $username);
                    }

                    // Excluir contratos do jogador
                    $stmtC = $this->conn->prepare("DELETE FROM contratos_jogador WHERE jogador = ?");
                    $stmtC->execute([$idApagar]);

                    // Preservar transferências concluídas entre clubes com snapshot de nome (sentinela -1) e limpar demais registros
                    $stmtTSnap = $this->conn->prepare("UPDATE transferencias SET jogador_nome = COALESCE(jogador_nome, ?), jogador = -1 WHERE jogador = ? AND status_execucao = 1 AND clubeOrigem <> 0 AND clubeDestino <> 0");
                    $stmtTSnap->execute([$nomeJogSnap, $idApagar]);
                    $stmtT = $this->conn->prepare("DELETE FROM transferencias WHERE jogador = ?");
                    $stmtT->execute([$idApagar]);

                    // Desvincular técnico caso este jogador tivesse perfil de treinador associado
                    try {
                        $stmtTecUnlink = $this->conn->prepare("UPDATE tecnico SET id_jogador = NULL WHERE id_jogador = ?");
                        $stmtTecUnlink->execute([$idApagar]);
                    } catch (\Throwable $e) {}

                    // Excluir o registro do jogador
                    $stmt = $this->conn->prepare("DELETE FROM " . $this->table_name . " WHERE ID = ?");
                    $ok = $stmt->execute([$idApagar]);

                    $this->conn->commit();
                    return $ok;
                } catch (\Throwable $e) {
                    if($this->conn->inTransaction()){
                        $this->conn->rollBack();
                    }
                    $this->ultimo_erro = formatarErroExclusaoSql($e);
                    error_log("Erro ao apagar jogador {$idApagar}: " . $e->getMessage());
                    return false;
                }
            }


  public function idPorNomePais($nomeJogador, $idPais, $tempId){
    // Tenta localizar pelo ID direto
    $query = "SELECT nome, id, pais FROM ". $this->table_name . " WHERE id = ?";
    $stmt = $this->conn->prepare($query);
    $stmt->bindParam(1, $tempId);
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($result !== false) {
      similar_text($result['nome'], $nomeJogador, $perc);
      if ($result['pais'] == $idPais && $perc > 80) {
        return $result['id'];
      }
    }
    // Fallback: busca por nome + país
    $newquery = "SELECT nome, id FROM ". $this->table_name . " WHERE pais = ? AND nome LIKE ?";
    $newstmt = $this->conn->prepare($newquery);
    $newstmt->bindParam(1, $idPais);
    $nomeLike = "%". $nomeJogador . "%";
    $newstmt->bindParam(2, $nomeLike);
    $newstmt->execute();
    $highest_perc = 0;
    $likely_id = 0;
    while ($newresult = $newstmt->fetch(PDO::FETCH_ASSOC)) {
      similar_text($newresult['nome'], $nomeJogador, $temp_perc);
      if ($temp_perc > 70 && $temp_perc > $highest_perc) {
        $highest_perc = $temp_perc;
        $likely_id = $newresult['id'];
      }
    }
    return $likely_id;
  }

  public function idPorNomeClube($nomeJogador, $idTime, $tempId){
     // Primeiro tenta pelo ID direto se existir e pertencer ao clube (via contrato)
    $query = "SELECT j.Nome, j.ID, c.clube FROM ". $this->table_name . " j 
              LEFT JOIN contratos_jogador c ON j.ID = c.jogador 
              WHERE j.ID = ? AND c.clube = ? AND c.tipoContrato = 0"; // tipoContrato 0 = contrato profissional/ativo
    $stmt = $this->conn->prepare($query);
    $stmt->bindParam(1, $tempId);
    $stmt->bindParam(2, $idTime);
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    if($result && $result['clube'] == $idTime){
        // Verifica similaridade do nome apenas para garantir (opcional, mas bom pra evitar ids errados de outros contextos)
        similar_text($result['Nome'], $nomeJogador, $perc);
        if($perc > 70){
            return $result['ID'];
        }
    }
    
    // Se não achou pelo ID, busca por nome no elenco do clube
    $newquery = "SELECT j.Nome, j.ID FROM ". $this->table_name . " j
                 INNER JOIN contratos_jogador c ON j.ID = c.jogador
                 WHERE c.clube = ? AND j.Nome LIKE ?";
    $newstmt = $this->conn->prepare($newquery);
    $newstmt->bindParam(1, $idTime);
    $nomeLike = "%". $nomeJogador . "%";
    $newstmt->bindParam(2, $nomeLike);
    $newstmt->execute();

    $highest_perc = 0;
    $likely_id = 0;
    while($newresult = $newstmt->fetch(PDO::FETCH_ASSOC)){
      similar_text($newresult['Nome'], $nomeJogador, $temp_perc);
      if($temp_perc > 70 && $temp_perc > $highest_perc){
        $highest_perc = $temp_perc;
        $likely_id = $newresult['ID'];
      }
    }

    return $likely_id;
  }

 public function coletarJogadoresTime($idTime){
   $idTime = htmlspecialchars(strip_tags($idTime));

   $query = "SELECT a.ID as idJogador, a.Nome as nomeJogador, FLOOR((DATEDIFF(CURDATE(), Nascimento))/365) as Idade, Mentalidade, CobradorFalta, StringPosicoes, (Nivel + c.ModificadorNivel) as Nivel, Marcacao, Desarme, VisaoJogo, Movimentacao, Cruzamentos, Cabeceamento, Tecnica, ControleBola, Finalizacao, FaroGol, Velocidade, Forca, Reflexos, Seguranca, Saidas, JogoAereo, Lancamentos, DefesaPenaltis, Determinacao, DeterminacaoOriginal, p.bandeira as Nacionalidade, posicoes.Sigla as siglaPosicao, c.capitao, c.cobrancaPenalti FROM jogador a LEFT JOIN paises p ON a.Pais = p.id LEFT JOIN contratos_jogador c ON c.jogador = a.ID LEFT JOIN posicoes ON posicoes.ID = c.posicaoBase WHERE c.clube = ? ORDER BY c.titularidade DESC, c.posicaoBase ASC";
   $stmt = $this->conn->prepare( $query );
   $stmt->bindParam(1, $idTime);
   $stmt->execute();

   return $stmt->fetchAll(PDO::FETCH_ASSOC);

 }

 public function coletarInformacoesJogador($idJogador, $idTime){
   $idJogador = htmlspecialchars(strip_tags($idJogador));
   $idTime = htmlspecialchars(strip_tags($idTime));

   $query = "SELECT a.ID as idJogador, a.Nome as nomeJogador, FLOOR((DATEDIFF(CURDATE(), Nascimento))/365) as Idade, Mentalidade, CobradorFalta, StringPosicoes, (Nivel + c.ModificadorNivel) as Nivel, Marcacao, Desarme, VisaoJogo, Movimentacao, Cruzamentos, Cabeceamento, Tecnica, ControleBola, Finalizacao, FaroGol, Velocidade, Forca, Reflexos, Seguranca, Saidas, JogoAereo, Lancamentos, DefesaPenaltis, Determinacao, DeterminacaoOriginal, p.bandeira as Nacionalidade FROM jogador a LEFT JOIN paises p ON a.Pais = p.id LEFT JOIN contratos_jogador c ON c.jogador = a.ID AND c.clube = ? WHERE c.jogador = ?";
   $stmt = $this->conn->prepare( $query );
   $stmt->bindParam(1, $idTime);
   $stmt->bindParam(2, $idJogador);

   $stmt->execute();

   return $stmt->fetchAll(PDO::FETCH_ASSOC);

 }

 public function enviarEmailProposta($idJogador, $clubeOrigem, $clubeDestino, $idTransferencia){
      $isLocalhost = (DIRECTORY_SEPARATOR === '\\')
          || in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost', '127.0.0.1']) 
          || (strpos($_SERVER['HTTP_HOST'] ?? '', 'localhost:') === 0);
      if ($isLocalhost) {
          return false;
      }

    $idJogador = htmlspecialchars(strip_tags($idJogador));
    $clubeOrigem = htmlspecialchars(strip_tags($clubeOrigem));
    $clubeDestino = htmlspecialchars(strip_tags($clubeDestino));
    $idTransferencia = htmlspecialchars(strip_tags($idTransferencia));

    if($clubeOrigem){
      $query = "SELECT usuarios.email FROM clube LEFT JOIN paises ON paises.id = clube.pais LEFT JOIN usuarios ON usuarios.id = paises.dono WHERE clube.id = ?";
    } else{
      $query = "SELECT usuarios.email FROM jogador LEFT JOIN paises ON paises.id = jogador.Pais LEFT JOIN usuarios ON usuarios.id = paises.dono WHERE jogador.id = ?";
    }
    $stmt = $this->conn->prepare($query);
    if($clubeOrigem){
      $stmt->bindParam(1,$clubeOrigem);
    } else{
      $stmt->bindParam(1,$idJogador);
    }
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);

    //return $result;

    $to = (!empty($result) && is_array($result)) ? ($result['email'] ?? '') : '';
    //$to = "lhsaia@gmail.com";
    $from = "no-reply@confusa.top";

    if (empty($to)) {
        return false;
    }

    // informações jogador
        $query = "SELECT Nome FROM jogador WHERE ID = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(1,$idJogador);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $nomeJogador = (!empty($result) && is_array($result)) ? ($result["Nome"] ?? "") : "";
    
    // informações clube destino
        $query = "SELECT Nome, Escudo FROM clube WHERE ID = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(1,$clubeDestino);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $nomeClube = (!empty($result) && is_array($result)) ? ($result["Nome"] ?? "") : "";
        $escudoClube = (!empty($result) && is_array($result)) ? ($result["Escudo"] ?? "") : "";
        if (!empty($escudoClube)) {
            $escudoUrl = 'https://confusa.top/images/escudos/' . implode('/', array_map('rawurlencode', explode('/', $escudoClube)));
            $imgHtml = "<img align='middle' height='60' src='" . $escudoUrl . "' alt='" . htmlspecialchars($nomeClube, ENT_QUOTES, 'UTF-8') . "'/>";
        } else {
            $imgHtml = "";
        }
        
    // informações transferência
        $query = "SELECT valor, emprestimo, encerramento, mensagens FROM transferencias WHERE ID = ?";
        $stmt = $this->conn->prepare($query);
        $stmt->bindParam(1,$idTransferencia);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $resArray = (!empty($result) && is_array($result)) ? $result : [];
        $valor = number_format((float)($resArray["valor"] ?? 0), 0, ',', ' ');
        $emprestimo = $resArray["emprestimo"] ?? false;
        $encerramento = $resArray["encerramento"] ?? "0000-00-00";
        $mensagens = $resArray["mensagens"] ?? "";
        
        if($emprestimo){
            $tipoTransferencia = "empréstimo";
        } else {
            $tipoTransferencia = "venda";
        }
        
        if($encerramento == "0000-00-00"){
            $finalPeriodo = " por tempo indeterminado";
        } else {
            $finalPeriodo = " até " . substr($encerramento, -2,2) . "/" . substr($encerramento, -5,2) . "/" . substr($encerramento, 0,4);
        }
 

        $subject = "[CONFUSA.top] " . $nomeClube . " fez uma proposta por " . $nomeJogador;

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
                    <td style='color: #64748b; font-weight: 600; width: 35%;'>Jogador:</td>
                    <td style='color: #0f172a; font-weight: 700;'>" . htmlspecialchars($nomeJogador) . "</td>
                </tr>
                <tr>
                    <td style='color: #64748b; font-weight: 600;'>Tipo:</td>
                    <td style='color: #0f172a; font-weight: 600; text-transform: capitalize;'>" . $tipoTransferencia . "</td>
                </tr>
                <tr>
                    <td style='color: #64748b; font-weight: 600;'>Valor da Oferta:</td>
                    <td style='color: #16a34a; font-weight: 700; font-size: 16px;'>F$ " . $valor . "</td>
                </tr>
                <tr>
                    <td style='color: #64748b; font-weight: 600;'>Duração:</td>
                    <td style='color: #475569;'>" . htmlspecialchars(ltrim($finalPeriodo)) . "</td>
                </tr>
            </table>

            {$mensagemExtraHtml}
        </div>

        <p style='color: #475569; font-size: 14px; line-height: 1.5; margin: 0; text-align: center;'>
            Acesse o portal para <strong>aceitar</strong>, <strong>rejeitar</strong> ou realizar uma <strong>contraproposta</strong>.
        </p>";

        $html_content = renderConfusaEmail([
            'title' => 'Nova Proposta de Transferência',
            'subtitle' => 'Seu clube recebeu uma proposta oficial de negociação no mercado.',
            'badge' => [
                'text' => 'Mercado de Transferências',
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

    if($sendSuccess){
      return true;
    } else {
      return false;
    }

 }

// resolver contratos de empréstimo ou tempo determinado
public function resolverContratosTempo(){
        // Primeiro, registrar a saída na tabela de transferências
        $query_log = "SELECT jogador, clube FROM contratos_jogador WHERE tipoContrato = 0 AND NOT encerramento = '0000-00-00' AND encerramento < CURDATE() AND clubeVinculado = 0";
        $stmt_log = $this->conn->prepare($query_log);
        $stmt_log->execute();
        
        while ($row = $stmt_log->fetch(PDO::FETCH_ASSOC)) {
            $query_insert = "INSERT INTO transferencias SET jogador = :jogador, clubeOrigem = :clubeOrigem, clubeDestino = 0, valor = 0, tipoTransferencia = 0, status_execucao = 1, emprestimo = 4";
            $stmt_insert = $this->conn->prepare($query_insert);
            $stmt_insert->bindParam(":jogador", $row['jogador']);
            $stmt_insert->bindParam(":clubeOrigem", $row['clube']);
            $stmt_insert->execute();
        }

        $query = "DELETE FROM contratos_jogador WHERE tipoContrato = 0 AND NOT encerramento = '0000-00-00' AND encerramento < CURDATE() AND clubeVinculado = 0";
        $stmt = $this->conn->prepare($query);
        if($stmt->execute()){
            return true;
        } else {
            return false;
        }
}

public function resolverEmprestimos(){
        // Primeiro, registrar o retorno na tabela de transferências
        $query_log = "SELECT jogador, clube, clubeVinculado FROM contratos_jogador WHERE tipoContrato = 0 AND NOT encerramento = '0000-00-00' AND encerramento < CURDATE() AND NOT clubeVinculado = 0";
        $stmt_log = $this->conn->prepare($query_log);
        $stmt_log->execute();
        
        $jogadoresRetornados = [];
        while ($row = $stmt_log->fetch(PDO::FETCH_ASSOC)) {
            $query_insert = "INSERT INTO transferencias SET jogador = :jogador, clubeOrigem = :clubeOrigem, clubeDestino = :clubeDestino, valor = 0, tipoTransferencia = 0, status_execucao = 1, emprestimo = 3";
            $stmt_insert = $this->conn->prepare($query_insert);
            $stmt_insert->bindParam(":jogador", $row['jogador']);
            $stmt_insert->bindParam(":clubeOrigem", $row['clube']);
            $stmt_insert->bindParam(":clubeDestino", $row['clubeVinculado']);
            $stmt_insert->execute();
            if ((int)$row['clube'] !== (int)$row['clubeVinculado']) {
                $jogadoresRetornados[] = (int)$row['jogador'];
            }
        }

        $query = "UPDATE contratos_jogador SET encerramento = '0000-00-00', clube = clubeVinculado, clubeVinculado = 0, titularidade = -1, capitao = 0, cobrancaPenalti = 0 WHERE tipoContrato = 0 AND NOT encerramento = '0000-00-00' AND encerramento < CURDATE() AND NOT clubeVinculado = 0";
        $stmt = $this->conn->prepare($query);
        if($stmt->execute()){
            foreach ($jogadoresRetornados as $jogId) {
                $this->limparSuspensoesClube($jogId);
            }
            return true;
        } else {
            return false;
        }
}


    function readAllAjax($item_pesquisado, $dono = null){
		$item_pesquisado = htmlspecialchars(strip_tags($item_pesquisado));
		$dono = ($dono !== null && $dono !== '') ? htmlspecialchars(strip_tags($dono)) : null;

        if($dono === null){
            $query = "SELECT
                        a.ID,
                        a.Nome,
                        a.Nascimento,
                        m.Nome AS Mentalidade,
                        r.Nome AS CobradorFalta,
                        a.StringPosicoes,
                        a.valor,
                        a.valorAtualizado,
                        a.Nivel,
                        a.disponibilidade,
                        a.data_falecimento,
                        p.id AS idPais,
                        p.dono AS idDonoPais,
                        p.sigla AS siglaPais,
                        p.bandeira AS bandeiraPais,
                        c.posicaoBase AS posicaoBase,
                        c.titularidade AS titularidade,
                        b.Nome AS clubeVinculado,
                        d.Nome AS clubeEmprestimo,
                        f.Nome AS clubeSelecao,
                        a.determinacaoOriginal,
                        a.Sexo AS sexo,
                        b.Escudo AS escudoClubeVinculado,
                        b.ID AS idClubeVinculado,
                        CASE 
                            WHEN a.data_falecimento IS NOT NULL THEN FLOOR((DATEDIFF(a.data_falecimento, a.Nascimento))/365) 
                            ELSE FLOOR((DATEDIFF(CURDATE(), a.Nascimento))/365) 
                        END AS Idade,
                        q.dono AS donoClubeVinculado,
                        a.foto,
                        a.referencia
                    FROM " . $this->table_name . " a
                    LEFT JOIN paises p ON a.Pais = p.id
                    LEFT JOIN contratos_jogador c ON a.ID = c.jogador AND c.tipoContrato = 0
                    LEFT JOIN clube b ON c.clube = b.id
                    LEFT JOIN paises q ON b.Pais = q.id
                    LEFT JOIN contratos_jogador e ON a.ID = e.jogador AND e.tipoContrato = 1
                    LEFT JOIN clube d ON e.clube = d.id
                    LEFT JOIN contratos_jogador s ON a.ID = s.jogador AND s.tipoContrato = 2
                    LEFT JOIN clube f ON s.clube = f.id
                    LEFT JOIN mentalidade m ON a.Mentalidade = m.ID
                    LEFT JOIN cobrador r ON a.CobradorFalta = r.ID
                    WHERE a.Nome LIKE ?
                    ORDER BY a.Nome ASC LIMIT 150";

            $stmt = $this->conn->prepare($query);
            $paramPesquisa = "%" . $item_pesquisado . "%";
            $stmt->bindParam(1, $paramPesquisa);
            $stmt->execute();
            return $stmt;
        } else if ((int)$dono === 0) {
            $stmtPaisesDono = $this->conn->query("SELECT id FROM paises WHERE dono = 0 OR dono IS NULL");
            $paisesIds = $stmtPaisesDono ? $stmtPaisesDono->fetchAll(PDO::FETCH_COLUMN) : [];
            $paisesIn = !empty($paisesIds) ? implode(',', array_map('intval', $paisesIds)) : '';

            $condPaisJogador = !empty($paisesIn)
                ? "(a.Pais IN (" . $paisesIn . ") OR a.Pais = 0 OR a.Pais IS NULL OR p.id IS NULL)"
                : "(a.Pais = 0 OR a.Pais IS NULL OR p.id IS NULL)";

            $condClubeSemDono = !empty($paisesIn)
                ? "(b.Pais IN (" . $paisesIn . ") OR b.Pais = 0 OR b.Pais IS NULL OR q.id IS NULL)"
                : "(b.Pais = 0 OR b.Pais IS NULL OR q.id IS NULL)";

            $condJogadorNaoDuplicado = !empty($paisesIn)
                ? "(a.Pais NOT IN (" . $paisesIn . ") AND a.Pais <> 0 AND a.Pais IS NOT NULL AND p.id IS NOT NULL)"
                : "(a.Pais <> 0 AND a.Pais IS NOT NULL AND p.id IS NOT NULL)";

            $query = "SELECT * FROM (
                SELECT
                    a.ID,
                    a.Nome,
                    a.Nascimento,
                    m.Nome AS Mentalidade,
                    r.Nome AS CobradorFalta,
                    a.StringPosicoes,
                    a.valor,
                    a.valorAtualizado,
                    a.Nivel,
                    a.disponibilidade,
                    a.data_falecimento,
                    p.id AS idPais,
                    p.dono AS idDonoPais,
                    p.sigla AS siglaPais,
                    p.bandeira AS bandeiraPais,
                    c.posicaoBase AS posicaoBase,
                    c.titularidade AS titularidade,
                    b.Nome AS clubeVinculado,
                    '' AS clubeEmprestimo,
                    '' AS clubeSelecao,
                    a.determinacaoOriginal,
                    a.Sexo AS sexo,
                    b.Escudo AS escudoClubeVinculado,
                    b.ID AS idClubeVinculado,
                    CASE 
                        WHEN a.data_falecimento IS NOT NULL THEN FLOOR((DATEDIFF(a.data_falecimento, a.Nascimento))/365) 
                        ELSE FLOOR((DATEDIFF(CURDATE(), a.Nascimento))/365) 
                    END AS Idade,
                    q.dono AS donoClubeVinculado,
                    a.foto,
                    a.referencia
                FROM " . $this->table_name . " a
                LEFT JOIN paises p ON a.Pais = p.id
                LEFT JOIN contratos_jogador c ON a.ID = c.jogador AND c.tipoContrato = 0
                LEFT JOIN clube b ON c.clube = b.id
                LEFT JOIN paises q ON b.Pais = q.id
                LEFT JOIN mentalidade m ON a.Mentalidade = m.ID
                LEFT JOIN cobrador r ON a.CobradorFalta = r.ID
                WHERE " . $condPaisJogador . " AND (:pesq1 = '' OR a.Nome LIKE :pesq2)

                UNION ALL

                SELECT
                    a.ID,
                    a.Nome,
                    a.Nascimento,
                    m.Nome AS Mentalidade,
                    r.Nome AS CobradorFalta,
                    a.StringPosicoes,
                    a.valor,
                    a.valorAtualizado,
                    a.Nivel,
                    a.disponibilidade,
                    a.data_falecimento,
                    p.id AS idPais,
                    p.dono AS idDonoPais,
                    p.sigla AS siglaPais,
                    p.bandeira AS bandeiraPais,
                    c.posicaoBase AS posicaoBase,
                    c.titularidade AS titularidade,
                    b.Nome AS clubeVinculado,
                    '' AS clubeEmprestimo,
                    '' AS clubeSelecao,
                    a.determinacaoOriginal,
                    a.Sexo AS sexo,
                    b.Escudo AS escudoClubeVinculado,
                    b.ID AS idClubeVinculado,
                    CASE 
                        WHEN a.data_falecimento IS NOT NULL THEN FLOOR((DATEDIFF(a.data_falecimento, a.Nascimento))/365) 
                        ELSE FLOOR((DATEDIFF(CURDATE(), a.Nascimento))/365) 
                    END AS Idade,
                    q.dono AS donoClubeVinculado,
                    a.foto,
                    a.referencia
                FROM clube b
                LEFT JOIN paises q ON b.Pais = q.id
                JOIN contratos_jogador c ON b.id = c.clube AND c.tipoContrato = 0
                JOIN " . $this->table_name . " a ON c.jogador = a.ID
                LEFT JOIN paises p ON a.Pais = p.id
                LEFT JOIN mentalidade m ON a.Mentalidade = m.ID
                LEFT JOIN cobrador r ON a.CobradorFalta = r.ID
                WHERE " . $condClubeSemDono . " AND " . $condJogadorNaoDuplicado . " AND (:pesq3 = '' OR a.Nome LIKE :pesq4)
            ) total_jogadores
            ORDER BY Nome ASC";

            $stmt = $this->conn->prepare($query);
            $stmt->bindValue(':pesq1', $item_pesquisado, PDO::PARAM_STR);
            $stmt->bindValue(':pesq2', "%" . $item_pesquisado . "%", PDO::PARAM_STR);
            $stmt->bindValue(':pesq3', $item_pesquisado, PDO::PARAM_STR);
            $stmt->bindValue(':pesq4', "%" . $item_pesquisado . "%", PDO::PARAM_STR);
            $stmt->execute();
            return $stmt;
        } else {
            $stmtPaisesDono = $this->conn->prepare("SELECT id FROM paises WHERE dono = ?");
            $stmtPaisesDono->execute([(int)$dono]);
            $paisesIds = $stmtPaisesDono->fetchAll(PDO::FETCH_COLUMN);

            if(empty($paisesIds)){
                $query = "SELECT a.ID, a.Nome, a.Nascimento, '' AS Mentalidade, '' AS CobradorFalta, a.StringPosicoes, a.valor, a.valorAtualizado, a.Nivel, a.disponibilidade, a.data_falecimento, 0 AS idPais, 0 AS idDonoPais, '' AS siglaPais, '' AS bandeiraPais, '' AS posicaoBase, 0 AS titularidade, '' AS clubeVinculado, '' AS clubeEmprestimo, '' AS clubeSelecao, a.determinacaoOriginal, a.Sexo AS sexo, '' AS escudoClubeVinculado, 0 AS idClubeVinculado, 0 AS Idade, 0 AS donoClubeVinculado, a.foto, a.referencia FROM " . $this->table_name . " a WHERE 1=0";
                return $this->conn->query($query);
            }

            $paisesIn = implode(',', array_map('intval', $paisesIds));

            $query = "SELECT * FROM (
                SELECT
                    a.ID,
                    a.Nome,
                    a.Nascimento,
                    m.Nome AS Mentalidade,
                    r.Nome AS CobradorFalta,
                    a.StringPosicoes,
                    a.valor,
                    a.valorAtualizado,
                    a.Nivel,
                    a.disponibilidade,
                    a.data_falecimento,
                    p.id AS idPais,
                    p.dono AS idDonoPais,
                    p.sigla AS siglaPais,
                    p.bandeira AS bandeiraPais,
                    c.posicaoBase AS posicaoBase,
                    c.titularidade AS titularidade,
                    b.Nome AS clubeVinculado,
                    '' AS clubeEmprestimo,
                    '' AS clubeSelecao,
                    a.determinacaoOriginal,
                    a.Sexo AS sexo,
                    b.Escudo AS escudoClubeVinculado,
                    b.ID AS idClubeVinculado,
                    CASE 
                        WHEN a.data_falecimento IS NOT NULL THEN FLOOR((DATEDIFF(a.data_falecimento, a.Nascimento))/365) 
                        ELSE FLOOR((DATEDIFF(CURDATE(), a.Nascimento))/365) 
                    END AS Idade,
                    q.dono AS donoClubeVinculado,
                    a.foto,
                    a.referencia
                FROM " . $this->table_name . " a
                JOIN paises p ON a.Pais = p.id AND a.Pais IN (" . $paisesIn . ")
                LEFT JOIN contratos_jogador c ON a.ID = c.jogador AND c.tipoContrato = 0
                LEFT JOIN clube b ON c.clube = b.id
                LEFT JOIN paises q ON b.Pais = q.id
                LEFT JOIN mentalidade m ON a.Mentalidade = m.ID
                LEFT JOIN cobrador r ON a.CobradorFalta = r.ID
                WHERE (:pesq1 = '' OR a.Nome LIKE :pesq2)

                UNION ALL

                SELECT
                    a.ID,
                    a.Nome,
                    a.Nascimento,
                    m.Nome AS Mentalidade,
                    r.Nome AS CobradorFalta,
                    a.StringPosicoes,
                    a.valor,
                    a.valorAtualizado,
                    a.Nivel,
                    a.disponibilidade,
                    a.data_falecimento,
                    p.id AS idPais,
                    p.dono AS idDonoPais,
                    p.sigla AS siglaPais,
                    p.bandeira AS bandeiraPais,
                    c.posicaoBase AS posicaoBase,
                    c.titularidade AS titularidade,
                    b.Nome AS clubeVinculado,
                    '' AS clubeEmprestimo,
                    '' AS clubeSelecao,
                    a.determinacaoOriginal,
                    a.Sexo AS sexo,
                    b.Escudo AS escudoClubeVinculado,
                    b.ID AS idClubeVinculado,
                    CASE 
                        WHEN a.data_falecimento IS NOT NULL THEN FLOOR((DATEDIFF(a.data_falecimento, a.Nascimento))/365) 
                        ELSE FLOOR((DATEDIFF(CURDATE(), a.Nascimento))/365) 
                    END AS Idade,
                    q.dono AS donoClubeVinculado,
                    a.foto,
                    a.referencia
                FROM clube b
                JOIN paises q ON b.Pais = q.id AND b.Pais IN (" . $paisesIn . ")
                JOIN contratos_jogador c ON b.id = c.clube AND c.tipoContrato = 0
                JOIN " . $this->table_name . " a ON c.jogador = a.ID AND (a.Pais NOT IN (" . $paisesIn . ") OR a.Pais IS NULL)
                LEFT JOIN paises p ON a.Pais = p.id
                LEFT JOIN mentalidade m ON a.Mentalidade = m.ID
                LEFT JOIN cobrador r ON a.CobradorFalta = r.ID
                WHERE (:pesq3 = '' OR a.Nome LIKE :pesq4)
            ) total_jogadores
            ORDER BY Nome ASC";

            $stmt = $this->conn->prepare($query);
            $stmt->bindValue(':pesq1', $item_pesquisado, PDO::PARAM_STR);
            $stmt->bindValue(':pesq2', "%" . $item_pesquisado . "%", PDO::PARAM_STR);
            $stmt->bindValue(':pesq3', $item_pesquisado, PDO::PARAM_STR);
            $stmt->bindValue(':pesq4', "%" . $item_pesquisado . "%", PDO::PARAM_STR);
            $stmt->execute();
            return $stmt;
        }
    }

        function alterarContrato($idJogador,$idClube, $encerramentoNovo){

        //verificar tipo transferencia
                $query_origem = "SELECT tipoContrato, clubeVinculado FROM contratos_jogador WHERE jogador=:jogador AND clube=:clube";

                $stmt = $this->conn->prepare( $query_origem );
                $stmt->bindParam(":jogador", $idJogador);
                $stmt->bindParam(":clube", $idClube);
                $stmt->execute();
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if($row == false){
                    $tipoContrato = 0;
                    $clubeVinculado = 0;
                } else {
                    $tipoContrato = $row['tipoContrato'];
                    $clubeVinculado = $row['clubeVinculado'];
                }

                $error_count = 0;
				
		
                $query_contrato = "UPDATE contratos_jogador SET encerramento = :encerramento   
                        WHERE
                            jogador=:jogador AND clube=:clube";
                $stmt = $this->conn->prepare( $query_contrato );
				$stmt->bindParam(":encerramento", $encerramentoNovo);
                $stmt->bindParam(":jogador", $idJogador);
                $stmt->bindParam(":clube", $idClube);
                if($stmt->execute()){
                } else {
                    $error_count++;
                }
            



            if($error_count == 0){
                return true;
            } else {
                return false;
            }

        }
		
		        function alterarInicioContrato($idJogador,$idClube, $inicioNovo){

                $query_contrato = "UPDATE transferencias SET data = :inicio   
                        WHERE
                            jogador=:jogador AND clubeDestino=:clube AND clubeOrigem=0 AND status_execucao = 1";
                $stmt = $this->conn->prepare( $query_contrato );
				$stmt->bindParam(":inicio", $inicioNovo);
                $stmt->bindParam(":jogador", $idJogador);
                $stmt->bindParam(":clube", $idClube);
                if($stmt->execute()){
					return true;
                } else {
                    return false;
                }
            

        }
		
		    function createSqlite(){
				
				$error_count = 0;

				//query principal
				$query = "INSERT OR REPLACE INTO
							" . $this->table_name . "(ID, Nome, Idade, Mentalidade, Potencial, CrescBase, CobradorFalta, Nivel) 
						VALUES
							(:id,:nomeJogador,:nascimento,:mentalidade,'0','0',:cobradorFalta,:nivel)";

				$stmt = $this->conn->prepare($query);

				$this->id=htmlspecialchars(strip_tags((string)$this->id));
				$this->nomeJogador=trim(html_entity_decode(strip_tags((string)$this->nomeJogador), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
				$this->nascimento=htmlspecialchars(strip_tags((string)$this->nascimento));
				$this->mentalidade = (int)strip_tags((string)$this->mentalidade);
				if ($this->mentalidade < 1 || $this->mentalidade > 8) {
					$this->mentalidade = 4;
				}
				$this->cobradorFalta=htmlspecialchars(strip_tags((string)$this->cobradorFalta));
				$this->nivel=htmlspecialchars(strip_tags((string)$this->nivel));
				
				$stmt->bindParam(":id", $this->id);
				$stmt->bindParam(":nomeJogador", $this->nomeJogador);
				$stmt->bindValue(":nascimento", $this->nascimento);
				$stmt->bindParam(":mentalidade", $this->mentalidade);
				$stmt->bindParam(":cobradorFalta", $this->cobradorFalta);
				$stmt->bindParam(":nivel", $this->nivel);
				
				if(!$stmt->execute()){
					$error_count++;
				}
				
				//query nacionalidade
				$query = "INSERT INTO
							nacionalidades(ID_Jogador, Nacionalidade)  
						VALUES 
							(:id,:pais) 
						ON CONFLICT DO NOTHING";

				$stmt = $this->conn->prepare($query);
				
				$this->pais=htmlspecialchars(strip_tags($this->pais));
				
				$stmt->bindParam(":id", $this->id);
				$stmt->bindParam(":pais", $this->pais);
				
				if(!$stmt->execute()){
					$error_count++;
				}
				
				//query posicoes
				$query = "INSERT INTO
					posicaojogador(Jogador, G, LD, LE, Z, AD, AE, V, MD, ME, MC, PD, PE, MA, Am, Aa)  
				VALUES 
					(:id,:g,:ld,:le,:z,:ad,:ae,:v,:md,:me,:mc,:pd,:pe,:ma,:am,:aa) 
				ON CONFLICT DO NOTHING";
		
				$stmt = $this->conn->prepare($query);
				
				$this->stringPosicoes=htmlspecialchars(strip_tags($this->stringPosicoes));
				
				$stmt->bindParam(":id", $this->id);
				$stmt->bindValue(":g", $this->stringPosicoes[0]);
				$stmt->bindValue(":ld", $this->stringPosicoes[1]);
				$stmt->bindValue(":le", $this->stringPosicoes[2]);
				$stmt->bindValue(":z", $this->stringPosicoes[3]);
				$stmt->bindValue(":ad", $this->stringPosicoes[4]);
				$stmt->bindValue(":ae", $this->stringPosicoes[5]);
				$stmt->bindValue(":v", $this->stringPosicoes[6]);
				$stmt->bindValue(":md", $this->stringPosicoes[7]);
				$stmt->bindValue(":me", $this->stringPosicoes[8]);
				$stmt->bindValue(":mc", $this->stringPosicoes[9]);
				$stmt->bindValue(":pd", $this->stringPosicoes[10]);
				$stmt->bindValue(":pe", $this->stringPosicoes[11]);
				$stmt->bindValue(":ma", $this->stringPosicoes[12]);
				$stmt->bindValue(":am", $this->stringPosicoes[13]);
				$stmt->bindValue(":aa", $this->stringPosicoes[14]);
				
				if(!$stmt->execute()){
					$error_count++;
				}
				
				
				if($this->stringPosicoes[0] != 1){
						//query atributos jogador
					$query = "INSERT INTO
						atributosjogador(Jogador, Marcacao, Desarme, VisaoJogo, Movimentacao, Cruzamentos, Cabeceamento, Tecnica, ControleBola, Finalizacao, FaroGol, Velocidade, Forca, Determinacao, determinacaoOriginal)   
					VALUES 
						(:id,:marcacao, :desarme, :visaoJogo,:movimentacao,:cruzamentos, :cabeceamento, :tecnica, :controleBola, :finalizacao,:faroGol, :velocidade, :forca, '1','1') 
					ON CONFLICT DO NOTHING";
			
					$stmt = $this->conn->prepare($query);
					
					$this->marcacao=htmlspecialchars(strip_tags($this->marcacao));
					$this->desarme=htmlspecialchars(strip_tags($this->desarme));
					$this->visaoJogo=htmlspecialchars(strip_tags($this->visaoJogo));
					$this->movimentacao=htmlspecialchars(strip_tags($this->movimentacao));
					$this->cruzamentos=htmlspecialchars(strip_tags($this->cruzamentos));
					$this->cabeceamento=htmlspecialchars(strip_tags($this->cabeceamento));
					$this->tecnica=htmlspecialchars(strip_tags($this->tecnica));
					$this->controleBola=htmlspecialchars(strip_tags($this->controleBola));
					$this->finalizacao=htmlspecialchars(strip_tags($this->finalizacao));
					$this->faroGol=htmlspecialchars(strip_tags($this->faroGol));
					$this->velocidade=htmlspecialchars(strip_tags($this->velocidade));
					$this->forca=htmlspecialchars(strip_tags($this->forca));
					
					$stmt->bindParam(":id", $this->id);
					$stmt->bindParam(":marcacao", $this->marcacao);
					$stmt->bindParam(":desarme", $this->desarme);
					$stmt->bindParam(":visaoJogo", $this->visaoJogo);
					$stmt->bindParam(":movimentacao", $this->movimentacao);
					$stmt->bindParam(":cruzamentos", $this->cruzamentos);
					$stmt->bindParam(":cabeceamento", $this->cabeceamento);
					$stmt->bindParam(":tecnica", $this->tecnica);
					$stmt->bindParam(":controleBola", $this->controleBola);
					$stmt->bindParam(":finalizacao", $this->finalizacao);
					$stmt->bindParam(":faroGol", $this->faroGol);
					$stmt->bindParam(":velocidade", $this->velocidade);
					$stmt->bindParam(":forca", $this->forca);
					
					if(!$stmt->execute()){
						$error_count++;
					}
				} else {
						//query atributos goleiro
					$query = "INSERT INTO
						atributosgoleiro(Goleiro, Reflexos, Seguranca, Saidas, JogoAereo, Lancamentos, DefesaPenaltis, Determinacao, determinacaoOriginal) 
					VALUES 
						(:id,:reflexos,:seguranca,:saidas,:jogoAereo,:lancamentos,:defesaPenaltis , '1','1') 
					ON CONFLICT DO NOTHING";
					
					$stmt = $this->conn->prepare($query);

					$this->reflexos=htmlspecialchars(strip_tags($this->reflexos));
					$this->seguranca=htmlspecialchars(strip_tags($this->seguranca));
					$this->saidas=htmlspecialchars(strip_tags($this->saidas));
					$this->jogoAereo=htmlspecialchars(strip_tags($this->jogoAereo));
					$this->lancamentos=htmlspecialchars(strip_tags($this->lancamentos));
					$this->defesaPenaltis=htmlspecialchars(strip_tags($this->defesaPenaltis));

					$stmt->bindParam(":id", $this->id);
					$stmt->bindParam(":reflexos", $this->reflexos);
					$stmt->bindParam(":seguranca", $this->seguranca);
					$stmt->bindParam(":saidas", $this->saidas);
					$stmt->bindParam(":jogoAereo", $this->jogoAereo);
					$stmt->bindParam(":lancamentos", $this->lancamentos);
					$stmt->bindParam(":defesaPenaltis", $this->defesaPenaltis);
					
					if(!$stmt->execute()){
						$error_count++;
					}
				}

				if($error_count == 0){
					return true;
				} else {
					return false;
				}

    }
	
	
	
	    function alterarAtributos($idJogador, $arrayJogador, $isGoleiro){


        $idJogador =htmlspecialchars(strip_tags($idJogador));
		$isGoleiro =htmlspecialchars(strip_tags($isGoleiro));



		if($isGoleiro){
			$query = "UPDATE
						" . $this->table_name . "
					SET
						Reflexos = :reflexos,
						Seguranca = :seguranca,
						Saidas = :saidas,
						JogoAereo = :jogoAereo,
						Lancamentos = :lancamentos,
						DefesaPenaltis = :defesaPenaltis
					WHERE ID = :idJogador";

			$stmt = $this->conn->prepare($query);
				
			$stmt->bindParam(':reflexos', $arrayJogador['reflexos']);
			$stmt->bindParam(':seguranca', $arrayJogador['seguranca']);
			$stmt->bindParam(':saidas', $arrayJogador['saidas']);
			$stmt->bindParam(':jogoAereo', $arrayJogador['jogoAereo']);
			$stmt->bindParam(':lancamentos', $arrayJogador['lancamentos']);
			$stmt->bindParam(':defesaPenaltis', $arrayJogador['defesaPenaltis']);
			$stmt->bindParam(':idJogador', $idJogador);
		} else {
			
			$query = "UPDATE
						" . $this->table_name . "
					SET
						Marcacao = :marcacao,
						Desarme = :desarme,
						VisaoJogo = :visaoJogo,
						Movimentacao = :movimentacao,
						Cruzamentos = :cruzamentos,
						Cabeceamento = :cabeceamento,
						Tecnica = :tecnica,
						ControleBola = :controleBola,
						Finalizacao = :finalizacao,
						FaroGol = :faroGol,
						Velocidade = :velocidade,
						Forca = :forca
					WHERE ID = :idJogador";

			$stmt = $this->conn->prepare($query);
			
			$stmt->bindParam(':marcacao', $arrayJogador['marcacao']);
			$stmt->bindParam(':desarme', $arrayJogador['desarme']);
			$stmt->bindParam(':visaoJogo', $arrayJogador['visaoJogo']);
			$stmt->bindParam(':movimentacao', $arrayJogador['movimentacao']);
			$stmt->bindParam(':cruzamentos', $arrayJogador['cruzamentos']);
			$stmt->bindParam(':cabeceamento', $arrayJogador['cabeceamento']);
			$stmt->bindParam(':tecnica', $arrayJogador['tecnica']);
			$stmt->bindParam(':controleBola', $arrayJogador['controleBola']);
			$stmt->bindParam(':finalizacao', $arrayJogador['finalizacao']);
			$stmt->bindParam(':faroGol', $arrayJogador['faroGol']);
			$stmt->bindParam(':velocidade', $arrayJogador['velocidade']);
			$stmt->bindParam(':forca', $arrayJogador['forca']);
			$stmt->bindParam(':idJogador', $idJogador);

		}

			if($stmt->execute()){
				return true;
			} else {
				return false;
			}

		}

    public function atualizarReferencia($idJogador, $referencia) {
        try {
            $query = "UPDATE " . $this->table_name . " SET referencia = :referencia WHERE ID = :id";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(":referencia", $referencia);
            $stmt->bindParam(":id", $idJogador);

            if ($stmt->execute()) {
                return true;
            }
            return false;
        } catch (PDOException $e) {
            if ($e->getCode() == 23000) { // Integrity constraint violation (Duplicate entry)
                return "DUPLICATE";
            }
            return false;
        }
    }

    private function ensureLogMergeTable() {
        try {
            $this->conn->exec("
                CREATE TABLE IF NOT EXISTS log_merge_atletas (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    id_principal INT NOT NULL,
                    nome_principal VARCHAR(255) NOT NULL,
                    id_secundario INT NOT NULL,
                    nome_secundario VARCHAR(255) NOT NULL,
                    id_usuario INT NOT NULL DEFAULT 0,
                    nome_usuario VARCHAR(255) DEFAULT NULL,
                    detalhes TEXT DEFAULT NULL,
                    data_merge DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_principal (id_principal),
                    INDEX idx_data (data_merge)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");
        } catch (Exception $e) {}
    }

    public function mergeAtletas($idPrincipal, $idSecundario, $idUsuario = 0, $nomeUsuario = 'Admin', $fotoEscolhida = null) {
        $idPrincipal = (int)$idPrincipal;
        $idSecundario = (int)$idSecundario;
        $idUsuario = (int)$idUsuario;

        if ($idPrincipal <= 0 || $idSecundario <= 0 || $idPrincipal === $idSecundario) {
            return ['success' => false, 'error' => 'IDs de atletas inválidos para o merge.'];
        }

        $this->ensureLogMergeTable();

        try {
            $this->conn->beginTransaction();

            // 1. Verificar se ambos os jogadores existem
            $stmtP = $this->conn->prepare("SELECT * FROM " . $this->table_name . " WHERE ID = ?");
            $stmtP->execute([$idPrincipal]);
            $jogadorPrincipal = $stmtP->fetch(PDO::FETCH_ASSOC);

            $stmtS = $this->conn->prepare("SELECT * FROM " . $this->table_name . " WHERE ID = ?");
            $stmtS->execute([$idSecundario]);
            $jogadorSecundario = $stmtS->fetch(PDO::FETCH_ASSOC);

            if (!$jogadorPrincipal || !$jogadorSecundario) {
                $this->conn->rollBack();
                return ['success' => false, 'error' => 'Um ou ambos os atletas não foram encontrados no banco de dados.'];
            }

            // Função auxiliar para checar se uma foto é personalizada (não default/placeholder)
            $isCustomFoto = function(?string $f): bool {
                if (!$f) return false;
                $fTrim = strtolower(trim($f));
                $defaults = ['default.webp', 'default.jpg', 'default.png', 'default-user.png', 'avatar.png', 'placeholder.png', 'null', 'none', ''];
                return !in_array($fTrim, $defaults, true);
            };

            // 2. Herança de foto, externalID ou referência
            $updates = [];
            $params = [];

            // Determinar qual foto manter
            $fotoFinal = null;
            if (!empty($fotoEscolhida) && is_string($fotoEscolhida)) {
                $fotoEscolhidaTrim = trim($fotoEscolhida);
                if ($fotoEscolhidaTrim === ($jogadorPrincipal['foto'] ?? '') || $fotoEscolhidaTrim === ($jogadorSecundario['foto'] ?? '')) {
                    $fotoFinal = $fotoEscolhidaTrim;
                }
            }

            if ($fotoFinal === null) {
                $principalHasCustom = $isCustomFoto($jogadorPrincipal['foto'] ?? null);
                $secundarioHasCustom = $isCustomFoto($jogadorSecundario['foto'] ?? null);

                if (!$principalHasCustom && $secundarioHasCustom) {
                    $fotoFinal = $jogadorSecundario['foto'];
                } elseif ($principalHasCustom) {
                    $fotoFinal = $jogadorPrincipal['foto'];
                }
            }

            if ($fotoFinal !== null && $fotoFinal !== ($jogadorPrincipal['foto'] ?? null)) {
                $updates[] = "foto = :foto";
                $params[':foto'] = $fotoFinal;
            }

            if ((empty($jogadorPrincipal['externalID']) || (int)$jogadorPrincipal['externalID'] === 0) && !empty($jogadorSecundario['externalID'])) {
                $updates[] = "externalID = :externalID";
                $params[':externalID'] = $jogadorSecundario['externalID'];
            }

            if ((empty($jogadorPrincipal['referencia']) || (int)$jogadorPrincipal['referencia'] === 0) && !empty($jogadorSecundario['referencia'])) {
                $updates[] = "referencia = :referencia";
                $params[':referencia'] = $jogadorSecundario['referencia'];
            }

            if (!empty($updates)) {
                $params[':id'] = $idPrincipal;
                $sqlUp = "UPDATE " . $this->table_name . " SET " . implode(", ", $updates) . " WHERE ID = :id";
                $stmtUp = $this->conn->prepare($sqlUp);
                $stmtUp->execute($params);
            }

            // 3. Migração de Contratos (contratos_jogador)
            $stmtContratosS = $this->conn->prepare("SELECT * FROM contratos_jogador WHERE jogador = ?");
            $stmtContratosS->execute([$idSecundario]);
            $contratosSecundario = $stmtContratosS->fetchAll(PDO::FETCH_ASSOC);

            $contratosMigradosCount = 0;
            foreach ($contratosSecundario as $cSec) {
                $tipoContrato = (int)$cSec['tipoContrato'];
                $stmtCheckCP = $this->conn->prepare("SELECT * FROM contratos_jogador WHERE jogador = ? AND tipoContrato = ?");
                $stmtCheckCP->execute([$idPrincipal, $tipoContrato]);
                $contratoPrincipalExistente = $stmtCheckCP->fetch(PDO::FETCH_ASSOC);

                if (!$contratoPrincipalExistente) {
                    $stmtMigraContrato = $this->conn->prepare("UPDATE contratos_jogador SET jogador = ? WHERE jogador = ? AND tipoContrato = ?");
                    $stmtMigraContrato->execute([$idPrincipal, $idSecundario, $tipoContrato]);
                    $contratosMigradosCount++;
                } else {
                    if ((int)$contratoPrincipalExistente['clube'] === 0 && (int)$cSec['clube'] > 0) {
                        $stmtDelCP = $this->conn->prepare("DELETE FROM contratos_jogador WHERE jogador = ? AND tipoContrato = ?");
                        $stmtDelCP->execute([$idPrincipal, $tipoContrato]);

                        $stmtMigraContrato = $this->conn->prepare("UPDATE contratos_jogador SET jogador = ? WHERE jogador = ? AND tipoContrato = ?");
                        $stmtMigraContrato->execute([$idPrincipal, $idSecundario, $tipoContrato]);
                        $contratosMigradosCount++;
                    } else {
                        $stmtDelCS = $this->conn->prepare("DELETE FROM contratos_jogador WHERE jogador = ? AND tipoContrato = ?");
                        $stmtDelCS->execute([$idSecundario, $tipoContrato]);
                    }
                }
            }

            $this->conn->prepare("DELETE FROM contratos_jogador WHERE jogador = ?")->execute([$idSecundario]);

            // 4. Migração de Transferências e Histórico
            $stmtTransf = $this->conn->prepare("UPDATE transferencias SET jogador = ? WHERE jogador = ?");
            $stmtTransf->execute([$idPrincipal, $idSecundario]);
            $transfCount = $stmtTransf->rowCount();

            // 5. Migração de Partidas e Escalações
            $stmtEsc1 = $this->conn->prepare("UPDATE jogos_clube_escalacao SET id_jogador = ? WHERE id_jogador = ?");
            $stmtEsc1->execute([$idPrincipal, $idSecundario]);
            $jogosClubeCount = $stmtEsc1->rowCount();

            $stmtEsc2 = $this->conn->prepare("UPDATE jogos_escalacao SET id_jogador = ? WHERE id_jogador = ?");
            $stmtEsc2->execute([$idPrincipal, $idSecundario]);
            $jogosSelecaoCount = $stmtEsc2->rowCount();

            // 6. Migração de Eventos de Partidas
            $stmtEv1 = $this->conn->prepare("UPDATE jogos_clube_eventos SET id_jogador = ? WHERE id_jogador = ?");
            $stmtEv1->execute([$idPrincipal, $idSecundario]);

            $stmtEv2 = $this->conn->prepare("UPDATE jogos_eventos SET id_jogador = ? WHERE id_jogador = ?");
            $stmtEv2->execute([$idPrincipal, $idSecundario]);

            $stmtEv3 = $this->conn->prepare("UPDATE competicao_eventos SET id_jogador = ? WHERE id_jogador = ?");
            $stmtEv3->execute([$idPrincipal, $idSecundario]);

            // 7. Migração de Suspensões e Logs
            $this->conn->prepare("UPDATE competicao_suspensos SET id_jogador = ? WHERE id_jogador = ?")->execute([$idPrincipal, $idSecundario]);
            $this->conn->prepare("UPDATE competicao_alteracoes_log SET id_jogador_saiu = ? WHERE id_jogador_saiu = ?")->execute([$idPrincipal, $idSecundario]);
            $this->conn->prepare("UPDATE competicao_alteracoes_log SET id_jogador_entrou = ? WHERE id_jogador_entrou = ?")->execute([$idPrincipal, $idSecundario]);

            // 8. Salvar Registro no Histórico de Logs
            $detalhesLog = json_encode([
                'contratos_migrados' => $contratosMigradosCount,
                'transferencias' => $transfCount,
                'jogos_clube' => $jogosClubeCount,
                'jogos_selecao' => $jogosSelecaoCount,
                'dados_preservados' => [
                    'nivel' => $jogadorPrincipal['Nivel'],
                    'pais' => $jogadorPrincipal['Pais'],
                    'nascimento' => $jogadorPrincipal['Nascimento']
                ],
                'dados_absorvidos' => [
                    'nivel' => $jogadorSecundario['Nivel'],
                    'pais' => $jogadorSecundario['Pais'],
                    'nascimento' => $jogadorSecundario['Nascimento']
                ]
            ], JSON_UNESCAPED_UNICODE);

            $stmtLog = $this->conn->prepare("
                INSERT INTO log_merge_atletas 
                (id_principal, nome_principal, id_secundario, nome_secundario, id_usuario, nome_usuario, detalhes, data_merge)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $stmtLog->execute([
                $idPrincipal,
                $jogadorPrincipal['Nome'],
                $idSecundario,
                $jogadorSecundario['Nome'],
                $idUsuario,
                $nomeUsuario,
                $detalhesLog
            ]);

            // 9. Excluir o atleta secundário do cadastro de jogadores
            $stmtDel = $this->conn->prepare("DELETE FROM " . $this->table_name . " WHERE ID = ?");
            $stmtDel->execute([$idSecundario]);

            $this->conn->commit();
            return ['success' => true];
        } catch (Exception $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            return ['success' => false, 'error' => 'Erro durante o merge: ' . $e->getMessage()];
        }
    }

    public function listarLogsMerge($limite = 50) {
        $this->ensureLogMergeTable();
        $limite = (int)$limite;
        if ($limite <= 0) $limite = 50;

        $stmt = $this->conn->prepare("SELECT * FROM log_merge_atletas ORDER BY data_merge DESC LIMIT " . $limite);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function buscarPossiveisDuplicatas() {
        // Busca direta e ultra-rápida em duas etapas para evitar travamento do MySQL
        $stmtNomes = $this->conn->query("
            SELECT Nome 
            FROM jogador 
            WHERE Nome IS NOT NULL AND Nome != '' 
            GROUP BY Nome 
            HAVING COUNT(*) > 1 
            ORDER BY COUNT(*) DESC, Nome ASC 
            LIMIT 50
        ");
        $nomes = $stmtNomes ? $stmtNomes->fetchAll(PDO::FETCH_COLUMN) : [];

        if (empty($nomes)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($nomes), '?'));
        $query = "
            SELECT 
                j.ID, j.Nome, j.Nivel, j.Pais as idPais,
                p.nome as pais, p.bandeira,
                c.Nome as clube
            FROM jogador j
            LEFT JOIN paises p ON j.Pais = p.id
            LEFT JOIN contratos_jogador cj ON j.ID = cj.jogador AND cj.tipoContrato = 0
            LEFT JOIN clube c ON cj.clube = c.ID
            WHERE j.Nome IN ($placeholders)
            ORDER BY j.Nome ASC, j.ID ASC
        ";

        $stmt = $this->conn->prepare($query);
        $stmt->execute($nomes);
        $atletas = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Agrupa os atletas pelo nome no PHP
        $grupos = [];
        foreach ($atletas as $a) {
            $chave = trim(mb_strtolower($a['Nome']));
            $grupos[$chave][] = $a;
        }

        // Monta os pares de comparação
        $duplicatas = [];
        foreach ($grupos as $lista) {
            $total = count($lista);
            for ($i = 0; $i < $total - 1; $i++) {
                for ($k = $i + 1; $k < $total; $k++) {
                    $a1 = $lista[$i];
                    $a2 = $lista[$k];

                    $mesmoPais = (!empty($a1['idPais']) && !empty($a2['idPais']) && $a1['idPais'] === $a2['idPais']);
                    $score = $mesmoPais ? 100 : 90;

                    $duplicatas[] = [
                        'id1' => $a1['ID'],
                        'nome1' => $a1['Nome'],
                        'nivel1' => $a1['Nivel'],
                        'idPais1' => $a1['idPais'],
                        'pais1' => $a1['pais'],
                        'bandeira1' => $a1['bandeira'],
                        'clube1' => $a1['clube'] ?? '',
                        'id2' => $a2['ID'],
                        'nome2' => $a2['Nome'],
                        'nivel2' => $a2['Nivel'],
                        'idPais2' => $a2['idPais'],
                        'pais2' => $a2['pais'],
                        'bandeira2' => $a2['bandeira'],
                        'clube2' => $a2['clube'] ?? '',
                        'match_score' => $score
                    ];

                    if (count($duplicatas) >= 100) {
                        break 3;
                    }
                }
            }
        }

        usort($duplicatas, function($a, $b) {
            if ($b['match_score'] !== $a['match_score']) {
                return $b['match_score'] <=> $a['match_score'];
            }
            return strcmp($a['nome1'], $b['nome1']);
        });

        return $duplicatas;
    }

    /**
     * Carrega todos os perfis da tabela `perfis` com chaves normalizadas em camelCase.
     *
     * @return array
     */
    public function listarPerfis() {
        try {
            require_once dirname(__DIR__) . '/lib/aderencia_jogador.php';
            $stmt = $this->conn->query("SELECT * FROM perfis ORDER BY ID");
            if (!$stmt) {
                return aderencia_mesclar_perfis([]);
            }
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $normalizados = [];
            foreach ($rows as $row) {
                $normalizados[] = aderencia_normalizar_registro($row);
            }
            return aderencia_mesclar_perfis($normalizados);
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Atualiza apenas StringPosicoes do jogador sem recalcular Valor (passe).
     *
     * @param int $idJogador
     * @param string $novaStringPosicoes
     * @return bool
     */
    public function atualizarStringPosicoesSemPasse($idJogador, $novaStringPosicoes) {
        $idJogadorInt = (int)$idJogador;
        $sp = (string)$novaStringPosicoes;
        if ($idJogadorInt <= 0 || !preg_match('/^[01]{15}$/', $sp) || strpos($sp, '1') === false) {
            return false;
        }

        $query = "UPDATE " . $this->table_name . " SET StringPosicoes = :sp WHERE ID = :id";
        $stmt = $this->conn->prepare($query);
        $stmt->bindValue(':sp', $sp, PDO::PARAM_STR);
        $stmt->bindValue(':id', $idJogadorInt, PDO::PARAM_INT);
        return $stmt->execute();
    }

}
?>
